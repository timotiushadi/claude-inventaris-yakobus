<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Models\Asset;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Support\PurchaseOrders\Payments\PurchaseOrderPaymentRecorder;
use App\Support\PurchaseOrders\Payments\PurchaseOrderPaymentState;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\PurchaseOrders\PurchaseOrderWriter;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsConcurrentWorker;
use Tests\Support\PurchaseOrderLifecycleProbe;
use Tests\Support\PurchaseOrderLifecycleUnguardedProbe;
use Tests\TestCase;

/**
 * Checkpoint 6.11c, M154 sampai M159 -- pembayaran PO dari proses PHP terpisah ke MySQL sungguhan. Pola M110/M149: penahan mengunci baris
 * PO, proses anak dimulai satu per satu dan ditunggu sampai BENAR-BENAR tertahan (`INNODB_TRX`), lalu penahan commit. Pintu dipanggil tanpa
 * transaksi luar (G-235). Penulis pembayaran hanya mengunci PO lalu baris pembayaran, tidak pernah aset (bebas siklus dengan Lifecycle).
 *  - M154: dua catat serentak (sisa tagihan hanya cukup untuk satu): tepat satu menang, yang kalah `stale_payments` (penjaga hitungan
 *    mendahului penjaga lebih bayar; kedua anak membawa hitungan yang sama), terbayar = satu nominal;
 *  - M155: dua pembatalan serentak atas baris yang sama: tepat satu baris pembatalan;
 *  - M156: catat lawan Batal PO (aset -> PO), dua urutan;
 *  - M157: catat lawan Tutup PO dengan unggah (aset -> PO -> usulan -> Tindak Lanjut), dua urutan, tanpa 1213;
 *  - M158: migrasi naik-turun-naik dua kali, nama kunci asing/indeks, UNIQUE pembatalan (1062);
 *  - M159: batalkan lawan catat dengan hitungan sama: tepat satu menang.
 * BATAS JUJUR: antrean kunci InnoDB tidak dijamin FIFO antar proses; tiap test balapan dijalankan 5x berturut-turut (`--filter`).
 * Catatan: `already_voided` lewat jalur kunci tidak dapat dicapai bersama penjaga hitungan (pembatalan pertama menaikkan hitungan);
 * cadangan UNIQUE dibuktikan di M158 (1062) dan PY22 (pemetaan).
 */
#[Group('mysql')]
class PurchaseOrderPaymentConcurrencyMySqlTest extends TestCase
{
    use BuildsConcurrencyWorld, RequiresMySqlTestDatabase, RunsConcurrentWorker;

    private Partner $vendor;

    private ?Asset $base = null;

    /** @var list<PurchaseOrder> */
    private array $createdOrders = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->vendor = Partner::factory()->create(['role' => Partner::ROLE_VENDOR, 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        $disk = Storage::disk(PurchaseOrderFiles::disk());

        foreach ($this->createdOrders as $order) {
            $disk->deleteDirectory("purchase-orders/{$order->tenant_id}/{$order->id}");
        }

        parent::tearDown();
    }

    /**
     * PO Terbit sungguhan (total '1000.00': tiga baris '0.10', '0.20', '999.70').
     */
    private function terbitOrder(): PurchaseOrder
    {
        $this->base ??= $this->makeAsset();
        $assets = [];

        foreach (['0.10', '0.20', '999.70'] as $price) {
            $assets[] = [Asset::factory()->create([
                'tenant_id' => $this->sy->id,
                'master_category_id' => $this->base->master_category_id,
                'master_item_id' => $this->base->master_item_id,
                'location_id' => $this->base->location_id,
                'division_id' => $this->base->division_id,
                'master_status_id' => $this->base->master_status_id,
            ]), $price];
        }

        $draft = app(PurchaseOrderWriter::class)->create([
            'po_type' => 'rutin',
            'mitra_id' => $this->vendor->id,
            'subject' => 'Perihal uji pembayaran PO',
            'items' => array_map(fn (array $pair): array => ['asset_id' => $pair[0]->id, 'unit_price' => $pair[1], 'quantity' => 1], $assets),
        ], null, $this->admin);
        $order = app(PurchaseOrderLifecycleProbe::class)->move($draft, PurchaseOrderStatus::Terbit, $this->admin);
        $this->createdOrders[] = $order;

        return $order;
    }

    private function revisionOf(PurchaseOrder $order): int
    {
        return (int) DB::table('purchase_orders')->where('id', $order->id)->value('revision');
    }

    private function orderRow(PurchaseOrder $order): object
    {
        return DB::table('purchase_orders')->where('id', $order->id)->first();
    }

    private function paid(PurchaseOrder $order): string
    {
        return PurchaseOrderPaymentState::paidTotal(PurchaseOrderPaymentState::entriesFor($order->id));
    }

    private function entries(PurchaseOrder $order): int
    {
        return PurchaseOrderPaymentState::entryCount(PurchaseOrderPaymentState::entriesFor($order->id));
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function recordJob(PurchaseOrder $order, string $amount, int $expectedCount): array
    {
        return ['po_payment_record', ['tenant_id' => $this->sy->id, 'po_id' => $order->id, 'user_id' => $this->admin->id, 'amount' => $amount, 'paid_on' => '2026-01-05', 'expected_entry_count' => $expectedCount]];
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function voidJob(PurchaseOrder $order, string $paymentId, int $expectedCount): array
    {
        return ['po_payment_void', ['tenant_id' => $this->sy->id, 'po_id' => $order->id, 'user_id' => $this->admin->id, 'payment_id' => $paymentId, 'reason' => 'Salah catat', 'expected_entry_count' => $expectedCount]];
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function cancelJob(PurchaseOrder $order): array
    {
        return ['po_cancel', ['tenant_id' => $this->sy->id, 'po_id' => $order->id, 'user_id' => $this->admin->id, 'reason' => 'Batal uji', 'expected_revision' => $this->revisionOf($order)]];
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function closeJob(PurchaseOrder $order, string $path): array
    {
        return ['po_close', ['tenant_id' => $this->sy->id, 'po_id' => $order->id, 'user_id' => $this->admin->id, 'path' => $path, 'expected_revision' => $this->revisionOf($order)]];
    }

    /**
     * @param  list<array<string, mixed>>  $results
     */
    private function assertNoDeadlock(array $results): void
    {
        foreach ($results as $result) {
            $this->assertNotSame('40001', $result['exception']['sql_state'] ?? null, 'Deadlock (1213) tidak boleh terjadi: '.json_encode($results));
        }
    }

    private function reasonOf(array $result): ?string
    {
        return $result['exception']['reason'] ?? null;
    }

    public function test_m154_two_concurrent_payments_that_exceed_the_total_leave_exactly_one_winner(): void
    {
        $order = $this->terbitOrder();

        $results = $this->raceBehindRowLock('purchase_orders', $order->id, [$this->recordJob($order, '600.00', 0), $this->recordJob($order, '600.00', 0)]);

        $this->assertNoDeadlock($results);
        $json = json_encode($results);
        $oks = array_map(fn (array $r): bool => $r['ok'], $results);
        $this->assertCount(1, array_filter($oks), $json);
        $loser = $results[array_search(false, $oks, true)];
        $this->assertSame('stale_payments', $this->reasonOf($loser), $json);
        $this->assertSame('600.00', $this->paid($order), 'Terbayar tidak pernah 1200,00: '.$json);
        $this->assertSame(1, $this->entries($order), $json);
    }

    /**
     * M154b: dua catat serentak dengan hitungan BERBEDA (A membawa 0, B membawa 1 = hitungan segar sesudah A): kegagalan lebih bayar
     * benar-benar dicapai. A dulu: A sukses, B `overpayment`; B dulu: B `stale_payments`, A sukses. Di kedua urutan terbayar '600.00'
     * dan satu baris. Mutasi pembukti: (a) hapus cek lebih bayar; (b) jumlah terbayar dibaca SEBELUM kunci PO (di luar transaksi) sementara
     * hitungan dibaca sesudah kunci.
     */
    public function test_m154b_two_concurrent_payments_with_different_counts_reach_the_overpayment_guard(): void
    {
        $order = $this->terbitOrder();

        $results = $this->raceBehindRowLock('purchase_orders', $order->id, [$this->recordJob($order, '600.00', 0), $this->recordJob($order, '600.00', 1)]);

        $this->assertNoDeadlock($results);
        $json = json_encode($results);
        $this->assertTrue($results[0]['ok'], $json);
        $this->assertFalse($results[1]['ok'], $json);
        $this->assertContains($this->reasonOf($results[1]), ['overpayment', 'stale_payments'], $json);
        $this->assertSame('600.00', $this->paid($order), 'Terbayar tidak pernah 1200,00: '.$json);
        $this->assertSame(1, $this->entries($order), $json);
    }

    /**
     * M155b: dua pembatalan serentak dengan hitungan berbeda (A membawa 1, B membawa 2 = segar sesudah A): A dulu -> B `already_voided`
     * lewat cek `exists()`; B dulu -> B `stale_payments`. Tepat satu baris pembatalan. Mutasi pembukti: hapus `exists()` DAN ubah UNIQUE
     * `pop_voids_unique` menjadi indeks biasa -> dua baris pembatalan.
     */
    public function test_m155b_two_concurrent_voids_with_different_counts_reach_the_already_voided_guard(): void
    {
        $order = $this->terbitOrder();
        $payment = app(PurchaseOrderPaymentRecorder::class)->record($order, ['amount' => '600.00', 'paid_on' => '2026-01-05'], null, 0, $this->admin);

        $results = $this->raceBehindRowLock('purchase_orders', $order->id, [$this->voidJob($order, $payment->id, 1), $this->voidJob($order, $payment->id, 2)]);

        $this->assertNoDeadlock($results);
        $json = json_encode($results);
        $this->assertTrue($results[0]['ok'], $json);
        $this->assertFalse($results[1]['ok'], $json);
        $this->assertContains($this->reasonOf($results[1]), ['already_voided', 'stale_payments'], $json);
        $this->assertSame(1, DB::table('purchase_order_payments')->where('voids_payment_id', $payment->id)->count(), $json);
    }

    public function test_m155_two_concurrent_voids_of_the_same_payment_write_exactly_one_void_row(): void
    {
        $order = $this->terbitOrder();
        $payment = app(PurchaseOrderPaymentRecorder::class)->record($order, ['amount' => '600.00', 'paid_on' => '2026-01-05'], null, 0, $this->admin);

        $results = $this->raceBehindRowLock('purchase_orders', $order->id, [$this->voidJob($order, $payment->id, 1), $this->voidJob($order, $payment->id, 1)]);

        $this->assertNoDeadlock($results);
        $json = json_encode($results);
        $oks = array_map(fn (array $r): bool => $r['ok'], $results);
        $this->assertCount(1, array_filter($oks), $json);
        $this->assertContains($this->reasonOf($results[array_search(false, $oks, true)]), ['stale_payments', 'already_voided'], $json);
        $this->assertSame(1, DB::table('purchase_order_payments')->where('voids_payment_id', $payment->id)->count(), 'Tepat satu baris pembatalan: '.$json);
        $this->assertSame('0.00', $this->paid($order));
    }

    public function test_m156_recording_against_cancelling_the_order_in_both_queue_orders(): void
    {
        foreach ([['record', 'cancel'], ['cancel', 'record']] as $queue) {
            $order = $this->terbitOrder();
            $jobs = array_map(fn (string $kind): array => $kind === 'record' ? $this->recordJob($order, '100.00', 0) : $this->cancelJob($order), $queue);

            $results = $this->raceBehindRowLock('purchase_orders', $order->id, $jobs);

            $this->assertNoDeadlock($results);
            $json = implode('>', $queue).' '.json_encode($results);
            $this->assertSame('dibatalkan', $this->orderRow($order)->status, $json);

            if ($queue[0] === 'record') {
                $this->assertSame([true, true], [$results[0]['ok'], $results[1]['ok']], $json);
                $this->assertSame(1, $this->entries($order), $json);
            } else {
                $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], $json);
                $this->assertSame('payment_not_allowed', $this->reasonOf($results[1]), $json);
                $this->assertSame(0, $this->entries($order), 'Tidak ada pembayaran pada PO yang sudah Dibatalkan: '.$json);
            }

            $this->assertSame(0, DB::table('assets')->whereNotNull('active_purchase_order_id')->count(), 'Klaim aset dilepas: '.$json);
        }
    }

    public function test_m157_recording_against_closing_the_order_with_an_upload_in_both_queue_orders(): void
    {
        foreach ([['record', 'close'], ['close', 'record']] as $queue) {
            $order = $this->terbitOrder();
            $probe = app(PurchaseOrderLifecycleUnguardedProbe::class);

            foreach ([PurchaseOrderStatus::DalamPengerjaan, PurchaseOrderStatus::Selesai] as $step) {
                $order = $probe->move(PurchaseOrder::query()->findOrFail($order->id), $step, $this->admin);
            }

            $lifecycle = app(PurchaseOrderLifecycle::class);
            $lifecycle->issueConfirmation(PurchaseOrder::query()->findOrFail($order->id), $this->revisionOf($order), $this->admin, 'Budi Santoso');
            $path = app(PurchaseOrderFiles::class)->storeConfirmation(UploadedFile::fake()->create('konfirmasi.pdf', 10, 'application/pdf'), $order->tenant_id, $order->id);
            $jobs = array_map(fn (string $kind): array => $kind === 'record' ? $this->recordJob($order, '100.00', 0) : $this->closeJob($order, $path), $queue);

            $results = $this->raceBehindRowLock('purchase_orders', $order->id, $jobs);

            $this->assertNoDeadlock($results);
            $json = implode('>', $queue).' '.json_encode($results);
            $this->assertSame([true, true], [$results[0]['ok'], $results[1]['ok']], $json);
            $this->assertSame('ditutup', $this->orderRow($order)->status, $json);
            $this->assertSame('100.00', $this->paid($order), $json);
            $this->assertSame(0, DB::table('assets')->whereNotNull('active_purchase_order_id')->count(), $json);
        }
    }

    public function test_m158_the_payment_migration_rolls_back_and_migrates_up_twice_with_named_constraints(): void
    {
        $path = 'database/migrations/2026_11_19_010001_create_purchase_order_payments_table.php';
        $foreignKeys = fn (): array => collect(DB::select(
            "SELECT CONSTRAINT_NAME AS n FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'purchase_order_payments' AND CONSTRAINT_TYPE = 'FOREIGN KEY'",
        ))->pluck('n')->sort()->values()->all();
        $indexes = fn (): array => collect(DB::select('SHOW INDEX FROM purchase_order_payments'))->pluck('Key_name')->unique()->sort()->values()->all();

        for ($round = 1; $round <= 2; $round++) {
            $this->assertSame(['pop_created_by_foreign', 'pop_order_foreign', 'pop_tenant_foreign', 'pop_voids_foreign'], $foreignKeys(), "Putaran {$round}: nama kunci asing.");
            $this->assertSame(['PRIMARY', 'pop_created_by_foreign', 'pop_order_created_idx', 'pop_tenant_idx', 'pop_voids_unique'], $indexes(), "Putaran {$round}: himpunan nama indeks.");
            $unique = collect(DB::select('SHOW INDEX FROM purchase_order_payments'))->firstWhere('Key_name', 'pop_voids_unique');
            $this->assertSame(0, (int) $unique->Non_unique);
            $this->assertSame('voids_payment_id', $unique->Column_name);

            $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => $path, '--force' => true]), "Putaran {$round}: rollback\n".Artisan::output());
            $this->assertFalse(Schema::hasTable('purchase_order_payments'));
            $this->assertSame([], $foreignKeys());
            $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());
        }

        // UNIQUE pembatalan (cadangan basis data atas "satu pembatalan per baris asal"): pelanggaran = 1062.
        $order = $this->terbitOrder();
        $row = ['tenant_id' => $this->sy->id, 'purchase_order_id' => $order->id, 'created_by' => $this->admin->id, 'created_at' => now()];
        DB::table('purchase_order_payments')->insert([...$row, 'id' => $origin = (string) Str::uuid(), 'paid_on' => '2026-01-05', 'amount' => '1.00']);
        DB::table('purchase_order_payments')->insert([...$row, 'id' => (string) Str::uuid(), 'voids_payment_id' => $origin, 'note' => 'a']);

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('purchase_order_payments')->insert([...$row, 'id' => (string) Str::uuid(), 'voids_payment_id' => $origin, 'note' => 'b']);
    }

    public function test_m159_voiding_against_recording_with_the_same_entry_count_leaves_exactly_one_winner(): void
    {
        foreach ([['void', 'record'], ['record', 'void']] as $queue) {
            $order = $this->terbitOrder();
            $payment = app(PurchaseOrderPaymentRecorder::class)->record($order, ['amount' => '600.00', 'paid_on' => '2026-01-05'], null, 0, $this->admin);
            $jobs = array_map(fn (string $kind): array => $kind === 'void' ? $this->voidJob($order, $payment->id, 1) : $this->recordJob($order, '100.00', 1), $queue);

            $results = $this->raceBehindRowLock('purchase_orders', $order->id, $jobs);

            $this->assertNoDeadlock($results);
            $json = implode('>', $queue).' '.json_encode($results);
            $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], $json);
            $this->assertSame('stale_payments', $this->reasonOf($results[1]), $json);
            $this->assertSame(2, $this->entries($order), 'Tepat satu baris baru: '.$json);
            $this->assertSame($queue[0] === 'void' ? '0.00' : '700.00', $this->paid($order), $json);
        }
    }
}
