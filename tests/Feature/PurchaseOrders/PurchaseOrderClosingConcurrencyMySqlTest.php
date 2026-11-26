<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Enums\VendorWorkPhotoKind;
use App\Models\Asset;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\VendorWorkPhoto;
use App\Models\WorkSession;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\PurchaseOrders\PurchaseOrderWriter;
use App\Support\VendorWork\VendorWorkRecorder;
use App\Support\WorkSessions\WorkSessionManager;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\BuildsConcurrencyWorld;
use Tests\Concerns\RequiresMySqlTestDatabase;
use Tests\Concerns\RunsConcurrentWorker;
use Tests\Support\PurchaseOrderLifecycleProbe;
use Tests\TestCase;

/**
 * Checkpoint 6.11a, M149 sampai M153 -- Selesai, Draft Konfirmasi, dan Tutup PO dari proses PHP terpisah ke MySQL sungguhan (rencana §5,
 * koreksi katalog Opus). Pola M110/M133: penahan mengunci satu baris (aset atau PO), proses anak dimulai satu per satu dan ditunggu
 * sampai BENAR-BENAR tertahan (`INNODB_TRX`), lalu penahan commit. Pintu dipanggil tanpa transaksi luar (G-235).
 *  - M149: Ditutup lawan Setujui usulan pada aset yang SAMA, dua urutan; tanpa 1213;
 *  - M150: Selesai lawan Buka Sesi, dua urutan: tepat satu menang, tidak pernah PO Selesai dengan sesi terbuka;
 *  - M151: dua Terbitkan Draft Konfirmasi serentak: tepat satu menang, yang kalah `confirmation_already_issued`;
 *  - M152: Selesai oleh sistem lawan Selesai oleh petugas: tepat SATU event ke Selesai; sistem menang -> petugas `stale_revision`
 *    (revisi diperiksa sebelum peta transisi), petugas menang -> sistem `false`;
 *  - M153: migrasi kolom Konfirmasi naik-turun-naik, nama kunci asing dan indeks.
 * Berkas scan Konfirmasi untuk anak ditulis ke disk `local` SUNGGUHAN (anak tidak berbagi `Storage::fake`) dan dibersihkan di tearDown.
 *
 * BATAS JUJUR: antrean kunci InnoDB tidak dijamin FIFO antar proses; tiap test balapan dijalankan 5x berturut-turut (`--filter`).
 */
#[Group('mysql')]
class PurchaseOrderClosingConcurrencyMySqlTest extends TestCase
{
    use BuildsConcurrencyWorld, RequiresMySqlTestDatabase, RunsConcurrentWorker;

    private Partner $vendor;

    private ?Asset $base = null;

    /** @var list<string> */
    private array $createdFiles = [];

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

        foreach ($this->createdFiles as $path) {
            $disk->delete($path);
        }

        foreach ($this->createdOrders as $order) {
            $disk->deleteDirectory("purchase-orders/{$order->tenant_id}/{$order->id}");
        }

        parent::tearDown();
    }

    private function lifecycle(): PurchaseOrderLifecycle
    {
        return app(PurchaseOrderLifecycle::class);
    }

    private function now(): CarbonImmutable
    {
        return CarbonImmutable::now('UTC');
    }

    /**
     * PO Dalam Pengerjaan sungguhan dengan `$count` aset: sesi dibuka, setiap aset dimulai lewat penulis resmi, `$propose` aset pertama
     * diusulkan (menunggu), foto lewat pabrik (tanpa berkas), setiap aset diselesaikan, lalu sesi DIKIRIM (tertutup). Crosscheck lolos
     * dan tidak ada sesi terbuka.
     *
     * @return array{order: PurchaseOrder, session: WorkSession, numbers: list<string>, proposals: list<string>}
     */
    private function world(int $count, int $propose = 0): array
    {
        $this->base ??= $this->makeAsset();
        $assets = [];

        for ($i = 0; $i < $count; $i++) {
            $assets[] = Asset::factory()->create([
                'tenant_id' => $this->sy->id,
                'master_category_id' => $this->base->master_category_id,
                'master_item_id' => $this->base->master_item_id,
                'location_id' => $this->base->location_id,
                'division_id' => $this->base->division_id,
                'master_status_id' => $this->base->master_status_id,
            ]);
        }

        $draft = app(PurchaseOrderWriter::class)->create([
            'po_type' => 'rutin',
            'mitra_id' => $this->vendor->id,
            'subject' => 'Perihal uji PO',
            'items' => array_map(fn (Asset $asset): array => ['asset_id' => $asset->id, 'unit_price' => '1000.00', 'quantity' => 1], $assets),
        ], null, $this->admin);
        $order = app(PurchaseOrderLifecycleProbe::class)->move($draft, PurchaseOrderStatus::Terbit, $this->admin);
        $session = app(WorkSessionManager::class)->open($order, 'SPK/UJI', null, $this->admin, $this->now())->session;
        $hash = (string) DB::table('work_sessions')->where('id', $session->id)->value('token_hash');
        $recorder = app(VendorWorkRecorder::class);
        $numbers = array_map(fn (Asset $asset): string => $asset->asset_number, $assets);
        $proposals = [];

        foreach ($numbers as $i => $number) {
            $work = $recorder->start($session->id, $hash, $number, $this->now());

            foreach ([VendorWorkPhotoKind::Before, VendorWorkPhotoKind::After] as $kind) {
                VendorWorkPhoto::factory()->create(['vendor_work_item_id' => $work->id, 'kind' => $kind]);
            }

            if ($i < $propose) {
                $proposals[] = $recorder->propose($session->id, $hash, $number, ['status_id' => $this->statusOf('RUSAK_BERAT')->id, 'note' => 'Catatan vendor'], $this->now())->id;
            }

            $recorder->finish($session->id, $hash, $number, [], $this->now());
        }

        app(WorkSessionManager::class)->submit($session, $hash, $this->now());
        $this->createdOrders[] = $order;

        return ['order' => $order, 'session' => $session, 'numbers' => $numbers, 'proposals' => $proposals];
    }

    private function revisionOf(PurchaseOrder $order): int
    {
        return (int) DB::table('purchase_orders')->where('id', $order->id)->value('revision');
    }

    /**
     * Selesai oleh petugas di proses induk (tanpa balapan), lalu Draft Konfirmasi diterbitkan bila diminta.
     */
    private function toSelesai(PurchaseOrder $order, bool $issueConfirmation): void
    {
        $this->lifecycle()->complete(PurchaseOrder::query()->findOrFail($order->id), $this->revisionOf($order), $this->admin);

        if ($issueConfirmation) {
            $this->lifecycle()->issueConfirmation(PurchaseOrder::query()->findOrFail($order->id), $this->revisionOf($order), $this->admin, 'Budi Santoso');
        }
    }

    /**
     * Scan Konfirmasi di disk SUNGGUHAN; jalur milik PO itu.
     */
    private function confirmationPath(PurchaseOrder $order): string
    {
        $path = app(PurchaseOrderFiles::class)->storeConfirmation(UploadedFile::fake()->create('konfirmasi.pdf', 10, 'application/pdf'), $order->tenant_id, $order->id);
        $this->createdFiles[] = $path;

        return $path;
    }

    private function assetId(string $number): string
    {
        return (string) DB::table('assets')->where('asset_number', $number)->value('id');
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function approveJob(string $proposalId): array
    {
        return ['vendor_proposal_decide', ['tenant_id' => $this->sy->id, 'method' => 'approve', 'proposal_id' => $proposalId, 'user_id' => $this->admin->id, 'note' => 'Catatan uji', 'attempt' => false]];
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function closeJob(PurchaseOrder $order): array
    {
        return ['po_close', ['tenant_id' => $this->sy->id, 'po_id' => $order->id, 'user_id' => $this->admin->id, 'path' => $this->confirmationPath($order), 'expected_revision' => $this->revisionOf($order)]];
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function completeJob(PurchaseOrder $order): array
    {
        return ['po_complete', ['tenant_id' => $this->sy->id, 'po_id' => $order->id, 'user_id' => $this->admin->id, 'expected_revision' => $this->revisionOf($order)]];
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function completeAfterJob(PurchaseOrder $order, WorkSession $session): array
    {
        return ['po_complete_after_submission', ['tenant_id' => $this->sy->id, 'po_id' => $order->id, 'session_id' => $session->id]];
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function openJob(PurchaseOrder $order): array
    {
        return ['work_session_open', ['tenant_id' => $this->sy->id, 'po_id' => $order->id, 'user_id' => $this->admin->id, 'spk_number' => 'SPK/BARU']];
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function confirmJob(PurchaseOrder $order, User $by, string $name): array
    {
        return ['po_issue_confirmation', ['tenant_id' => $this->sy->id, 'po_id' => $order->id, 'user_id' => $by->id, 'expected_revision' => $this->revisionOf($order), 'me_name' => $name]];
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

    private function orderRow(PurchaseOrder $order): object
    {
        return DB::table('purchase_orders')->where('id', $order->id)->first();
    }

    private function eventsTo(PurchaseOrder $order, string $status): int
    {
        return DB::table('purchase_order_status_events')->where('purchase_order_id', $order->id)->where('to_status', $status)->count();
    }

    /**
     * INVARIAN klaim: setiap aset bertanda punya TEPAT satu baris berklaim pada PO yang sama, dan sebaliknya.
     */
    private function assertClaimInvariant(): void
    {
        $marked = DB::table('assets')->whereNotNull('active_purchase_order_id')->pluck('active_purchase_order_id', 'id')->all();
        $claims = DB::table('purchase_order_items')->whereNotNull('active_asset_id')->get(['purchase_order_id', 'active_asset_id']);
        $this->assertCount(count($marked), $claims);

        foreach ($claims as $claim) {
            $this->assertSame($claim->purchase_order_id, $marked[$claim->active_asset_id] ?? null);
        }
    }

    /**
     * INVARIAN usulan: slot terisi <=> usulan menunggu; setiap usulan yang diputuskan punya TEPAT satu Tindak Lanjut.
     */
    private function assertProposalInvariant(): void
    {
        $this->assertSame(0, DB::table('vendor_status_proposals')->where('decision', 'menunggu')->whereNull('pending_asset_id')->count());
        $this->assertSame(0, DB::table('vendor_status_proposals')->where('decision', '!=', 'menunggu')->whereNotNull('pending_asset_id')->count());
        $this->assertSame(0, DB::table('vendor_status_proposals as p')->leftJoin('follow_up_items as f', 'f.vendor_status_proposal_id', '=', 'p.id')->where('p.decision', '!=', 'menunggu')->whereNull('f.id')->count());
        $this->assertSame(0, DB::table('follow_up_items as f')->join('vendor_status_proposals as p', 'p.id', '=', 'f.vendor_status_proposal_id')->where('p.decision', 'menunggu')->count());
    }

    /**
     * M149: Ditutup lawan Setujui usulan pada aset YANG SAMA (penahan mengunci baris aset itu), dua urutan, tanpa 1213.
     *  - Setujui dulu: Setujui dan Ditutup berhasil; usulan itu `disetujui` (tanpa penanda otomatis), status aset berubah, usulan lain
     *    ditolak otomatis `po_ditutup`; tepat satu Tindak Lanjut per usulan; klaim dilepas.
     *  - Ditutup dulu: Setujui `already_decided`; kedua usulan ditolak otomatis `po_ditutup`; status aset TIDAK berubah.
     * Mutasi pembukti: usulan dikunci SEBELUM aset di awal `transitionLocked` -> siklus (usulan, aset) -> 1213.
     */
    public function test_m149_closing_against_approving_a_proposal_on_the_same_asset_in_both_queue_orders(): void
    {
        foreach ([['approve', 'close'], ['close', 'approve']] as $queue) {
            ['order' => $order, 'numbers' => $numbers, 'proposals' => $ids] = $this->world(2, 2);
            $this->toSelesai($order, true);
            $jobs = array_map(fn (string $kind): array => $kind === 'approve' ? $this->approveJob($ids[0]) : $this->closeJob($order), $queue);

            $results = $this->raceBehindRowLock('assets', $this->assetId($numbers[0]), $jobs);

            $this->assertNoDeadlock($results);
            $json = implode('>', $queue).' '.json_encode($results);
            $first = DB::table('vendor_status_proposals')->where('id', $ids[0])->first();
            $second = DB::table('vendor_status_proposals')->where('id', $ids[1])->first();
            $this->assertSame('ditutup', $this->orderRow($order)->status, $json);
            $this->assertSame('ditolak', $second->decision, $json);
            $this->assertSame('po_ditutup', $second->auto_rejection, $json);
            $this->assertSame(2, DB::table('follow_up_items')->whereIn('vendor_status_proposal_id', $ids)->count(), 'Tepat satu Tindak Lanjut per usulan: '.$json);
            $this->assertSame(1, DB::table('follow_up_items')->where('vendor_status_proposal_id', $ids[0])->count(), $json);

            if ($queue[0] === 'approve') {
                $this->assertSame([true, true], [$results[0]['ok'], $results[1]['ok']], $json);
                $this->assertSame('disetujui', $first->decision, $json);
                $this->assertNull($first->auto_rejection, $json);
                $this->assertSame($this->statusOf('RUSAK_BERAT')->id, DB::table('assets')->where('id', $this->assetId($numbers[0]))->value('master_status_id'), $json);
            } else {
                $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], $json);
                $this->assertSame('already_decided', $this->reasonOf($results[1]), $json);
                $this->assertSame('ditolak', $first->decision, $json);
                $this->assertSame('po_ditutup', $first->auto_rejection, $json);
                $this->assertSame($this->statusOf('BAIK')->id, DB::table('assets')->where('id', $this->assetId($numbers[0]))->value('master_status_id'), $json);
            }

            $this->assertSame(0, DB::table('assets')->whereIn('asset_number', $numbers)->whereNotNull('active_purchase_order_id')->count(), $json);
            $this->assertProposalInvariant();
            $this->assertClaimInvariant();
        }
    }

    /**
     * M150: Selesai oleh petugas lawan Buka Sesi (penahan mengunci baris PO; kedua anak tertahan di kunci PO), dua urutan. Buka dulu:
     * sesi tersimpan, Selesai `open_session` (PO tetap Dalam Pengerjaan). Selesai dulu: Buka `po_status_not_allowed`, tidak ada sesi baru.
     * Tidak pernah PO Selesai dengan sesi terbuka. Mutasi pembukti (DUA, keduanya harus merah): (i) sesi terbuka dibaca DI LUAR transaksi
     * (sebelum antre); (ii) dibaca di dalam transaksi tetapi SEBELUM kunci aset (snapshot terbentuk sebelum Buka commit).
     */
    public function test_m150_completing_against_opening_a_session_in_both_queue_orders(): void
    {
        foreach ([['open', 'complete'], ['complete', 'open']] as $queue) {
            ['order' => $order] = $this->world(1);
            $sessionsBefore = DB::table('work_sessions')->where('purchase_order_id', $order->id)->count();
            $jobs = array_map(fn (string $kind): array => $kind === 'open' ? $this->openJob($order) : $this->completeJob($order), $queue);

            $results = $this->raceBehindRowLock('purchase_orders', $order->id, $jobs);

            $this->assertNoDeadlock($results);
            $json = implode('>', $queue).' '.json_encode($results);
            $openSessions = DB::table('work_sessions')->where('purchase_order_id', $order->id)->whereNull('closed_at')->count();

            if ($queue[0] === 'open') {
                $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], $json);
                $this->assertSame('open_session', $this->reasonOf($results[1]), $json);
                $this->assertSame('dalam_pengerjaan', $this->orderRow($order)->status, $json);
                $this->assertSame(1, $openSessions, $json);
                $this->assertSame($sessionsBefore + 1, DB::table('work_sessions')->where('purchase_order_id', $order->id)->count(), $json);
            } else {
                $this->assertSame([true, false], [$results[0]['ok'], $results[1]['ok']], $json);
                $this->assertSame('po_status_not_allowed', $this->reasonOf($results[1]), $json);
                $this->assertSame('selesai', $this->orderRow($order)->status, $json);
                $this->assertSame(0, $openSessions, $json);
                $this->assertSame($sessionsBefore, DB::table('work_sessions')->where('purchase_order_id', $order->id)->count(), $json);
            }

            $this->assertFalse($openSessions > 0 && $this->orderRow($order)->status === 'selesai', 'Tidak pernah PO Selesai dengan sesi terbuka: '.$json);
            $this->assertClaimInvariant();
        }
    }

    /**
     * M151: dua Terbitkan Draft Konfirmasi serentak (penahan mengunci baris PO) oleh dua pengguna: tepat satu menang, yang kalah
     * `confirmation_already_issued`; `confirmation_issued_by` dan nama = pemenang; revisi dan event tidak berubah. Mutasi pembukti: cek
     * isi-sekali dibaca dari bacaan SEBELUM kunci -> yang kalah berakhir di `confirmationColumnAlreadySet` (tanpa reason).
     */
    public function test_m151_two_concurrent_confirmation_issues_leave_exactly_one_winner(): void
    {
        ['order' => $order] = $this->world(1);
        $this->toSelesai($order, false);
        $other = User::factory()->create();
        $revision = $this->revisionOf($order);
        $events = DB::table('purchase_order_status_events')->where('purchase_order_id', $order->id)->count();
        $jobs = [$this->confirmJob($order, $this->admin, 'Pertama'), $this->confirmJob($order, $other, 'Kedua')];

        $results = $this->raceBehindRowLock('purchase_orders', $order->id, $jobs);

        $this->assertNoDeadlock($results);
        $json = json_encode($results);
        $oks = array_map(fn (array $r): bool => $r['ok'], $results);
        $this->assertCount(1, array_filter($oks), $json);
        $winner = array_search(true, $oks, true);
        $loser = 1 - $winner;
        $this->assertSame('confirmation_already_issued', $this->reasonOf($results[$loser]), $json);
        $row = $this->orderRow($order);
        $this->assertSame([$this->admin->id, $other->id][$winner], $row->confirmation_issued_by, $json);
        $this->assertSame(['Pertama', 'Kedua'][$winner], $row->confirmation_me_name, $json);
        $this->assertSame($revision, (int) $row->revision, $json);
        $this->assertSame($events, DB::table('purchase_order_status_events')->where('purchase_order_id', $order->id)->count(), $json);
    }

    /**
     * M152: Selesai oleh sistem (sesudah Kirim) lawan Selesai oleh petugas (penahan mengunci baris PO), dua urutan. Himpunan sah:
     * sistem menang -> petugas `stale_revision` (revisi diperiksa sebelum peta transisi); petugas menang -> sistem `false` tanpa
     * pengecualian. Di kedua urutan tepat SATU event ke Selesai dan revisi +1. Mutasi pembukti: `$from` dibaca dari model yang belum
     * dikunci (bukan baris terkunci) -> sistem yang kalah menulis event kedua.
     */
    public function test_m152_system_completion_against_the_officer_completion_in_both_queue_orders(): void
    {
        foreach ([['system', 'officer'], ['officer', 'system']] as $queue) {
            ['order' => $order, 'session' => $session] = $this->world(1);
            $revision = $this->revisionOf($order);
            $jobs = array_map(fn (string $kind): array => $kind === 'system' ? $this->completeAfterJob($order, $session) : $this->completeJob($order), $queue);

            $results = $this->raceBehindRowLock('purchase_orders', $order->id, $jobs);

            $this->assertNoDeadlock($results);
            $json = implode('>', $queue).' '.json_encode($results);
            $this->assertSame('selesai', $this->orderRow($order)->status, $json);
            $this->assertSame($revision + 1, $this->revisionOf($order), $json);
            $this->assertSame(1, $this->eventsTo($order, 'selesai'), 'Tepat satu event ke Selesai: '.$json);

            if ($queue[0] === 'system') {
                $this->assertTrue($results[0]['ok'] && $results[0]['data']['completed'], $json);
                $this->assertFalse($results[1]['ok'], $json);
                $this->assertSame('stale_revision', $this->reasonOf($results[1]), $json);
                $this->assertNull(DB::table('purchase_order_status_events')->where('purchase_order_id', $order->id)->where('to_status', 'selesai')->value('actor_user_id'), $json);
            } else {
                $this->assertTrue($results[0]['ok'], $json);
                $this->assertTrue($results[1]['ok'] && $results[1]['data']['completed'] === false, $json);
                $this->assertSame($this->admin->id, DB::table('purchase_order_status_events')->where('purchase_order_id', $order->id)->where('to_status', 'selesai')->value('actor_user_id'), $json);
            }

            $this->assertClaimInvariant();
        }
    }

    /**
     * M153: migrasi kolom Konfirmasi naik-turun-naik (dua putaran): kunci asing `po_confirmation_issued_by_foreign` ada sesudah naik
     * (menurut `information_schema`), kolom, kunci asing, dan indeksnya hilang sesudah `down()`. Mutasi pembukti: `down()` tanpa
     * `dropForeign` -> pembuangan kolom ditolak MySQL (galat 1828) dan rollback gagal.
     */
    public function test_m153_the_confirmation_migration_rolls_back_and_migrates_up_twice_with_the_named_foreign_key(): void
    {
        $path = 'database/migrations/2026_11_18_010001_add_confirmation_columns_to_purchase_orders_table.php';
        $columns = ['confirmation_issued_at', 'confirmation_issued_by', 'confirmation_me_name', 'confirmation_scan_path'];
        $foreignKeys = fn (): array => array_map(fn (object $row): string => $row->CONSTRAINT_NAME, DB::select(
            "SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'purchase_orders' AND CONSTRAINT_TYPE = 'FOREIGN KEY' AND CONSTRAINT_NAME LIKE 'po_confirmation%'",
        ));
        $indexesOnColumn = fn (): int => (int) DB::selectOne(
            "SELECT COUNT(*) AS c FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'purchase_orders' AND COLUMN_NAME = 'confirmation_issued_by'",
        )->c;

        for ($round = 1; $round <= 2; $round++) {
            $this->assertSame(['po_confirmation_issued_by_foreign'], $foreignKeys(), "Putaran {$round}: nama kunci asing sesudah naik.");
            $this->assertGreaterThanOrEqual(1, $indexesOnColumn());
            $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => $path, '--force' => true]), "Putaran {$round}: rollback\n".Artisan::output());

            foreach ($columns as $column) {
                $this->assertFalse(Schema::hasColumn('purchase_orders', $column), "{$column} hilang sesudah down()");
            }

            $this->assertSame([], $foreignKeys(), 'Kunci asing hilang sesudah down().');
            $this->assertSame(0, $indexesOnColumn(), 'Indeks kunci asing hilang sesudah down().');
            $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());
        }

        $this->assertSame(['po_confirmation_issued_by_foreign'], $foreignKeys());
    }
}
