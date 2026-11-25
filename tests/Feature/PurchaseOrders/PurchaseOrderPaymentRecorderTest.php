<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\PurchaseOrderPaymentStatus;
use App\Enums\PurchaseOrderStatus;
use App\Exceptions\AppendOnlyRecordException;
use App\Exceptions\PurchaseOrderPaymentException;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderPayment;
use App\Support\PurchaseOrders\Payments\PurchaseOrderPaymentState;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Concerns\BuildsPurchaseOrderPayments;
use Tests\Concerns\BuildsPurchaseOrders;
use Tests\TestCase;

/**
 * Checkpoint 6.11c, PY1 sampai PY20 (SQLite) -- penulis tunggal pembayaran PO: bentuk baris, status PO yang boleh, lebih bayar,
 * presisi sen, tanggal bayar WIB, invoice (jalur, pembuangan saat gagal), hitungan basi, koreksi lewat pembatalan, hanya-tambah,
 * isolasi tenant, penjaga model, dan urutan pernyataan (kunci PO pernyataan pertama transaksi). Nilai uang dibandingkan sebagai string.
 * Bukti kunci sungguhan ada di grup `mysql` (`PurchaseOrderPaymentConcurrencyMySqlTest`).
 */
class PurchaseOrderPaymentRecorderTest extends TestCase
{
    use BuildsPurchaseOrderPayments, BuildsPurchaseOrders, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
        Storage::fake(PurchaseOrderFiles::disk());
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->create('invoice.pdf', 10, 'application/pdf');
    }

    /**
     * @return list<string>
     */
    private function storedFiles(): array
    {
        return Storage::disk(PurchaseOrderFiles::disk())->allFiles('purchase-orders');
    }

    private function reasonOf(Closure $call): string
    {
        try {
            $call();
        } catch (PurchaseOrderPaymentException $e) {
            return (string) $e->reason;
        }

        return 'NO-EXCEPTION';
    }

    private function rowCount(?PurchaseOrder $order = null): int
    {
        return PurchaseOrderPayment::query()->when($order !== null, fn ($q) => $q->where('purchase_order_id', $order->id))->count();
    }

    /**
     * Urutan kejadian basis data selama `$call`: 'BEGIN' untuk awal transaksi, selain itu SQL.
     *
     * @return list<string>
     */
    private function trace(Closure $call): array
    {
        $events = [];
        Event::listen(TransactionBeginning::class, function () use (&$events): void {
            $events[] = 'BEGIN';
        });
        DB::listen(function ($query) use (&$events): void {
            $events[] = $query->sql;
        });

        $call();

        return $events;
    }

    private function assertFirstStatementInTransactionLocksTheOrder(array $events): void
    {
        $begin = array_search('BEGIN', $events, true);
        $this->assertNotFalse($begin, 'Pintu membuka transaksi.');
        $first = $events[$begin + 1] ?? '';
        $this->assertStringContainsString('"purchase_orders"', $first, 'Pernyataan pertama transaksi = kunci baris PO: '.$first);
        $this->assertStringNotContainsString('purchase_order_payments', $first);
        $this->assertStringNotContainsString('purchase_order_items', $first);
    }

    public function test_py1_a_payment_is_one_row_and_never_touches_the_order(): void
    {
        $order = $this->termsOrder();
        $before = DB::table('purchase_orders')->where('id', $order->id)->first();
        $events = DB::table('purchase_order_status_events')->where('purchase_order_id', $order->id)->count();
        $user = $this->poUser('bendahara');

        $trace = $this->trace(fn () => $this->recordPaymentForTest($order, '600.00', $user, '2026-10-14', null, '  uang muka '));

        $row = PurchaseOrderPayment::query()->firstOrFail();
        $this->assertSame('600.00', $row->amount);
        $this->assertSame('2026-10-14', $row->paid_on->toDateString());
        $this->assertSame($user->id, $row->created_by);
        $this->assertSame($this->tenant->id, $row->tenant_id);
        $this->assertSame($order->id, $row->purchase_order_id);
        $this->assertNull($row->voids_payment_id);
        $this->assertNull($row->invoice_path);
        $this->assertSame('uang muka', $row->note);
        $this->assertEquals($before, DB::table('purchase_orders')->where('id', $order->id)->first(), 'Revisi, status, updated_at PO tidak berubah.');
        $this->assertSame($events, DB::table('purchase_order_status_events')->where('purchase_order_id', $order->id)->count());
        $this->assertFirstStatementInTransactionLocksTheOrder($trace);
    }

    public function test_py2_draft_and_cancelled_orders_refuse_payments_and_the_invoice_is_discarded(): void
    {
        $draft = $this->makeDraft([$this->poAsset()]);
        $cancelled = $this->makeDraft([$this->poAsset()]);
        app(PurchaseOrderLifecycle::class)->cancel($cancelled, 'Batal uji', $cancelled->revision, $this->poUser());

        foreach ([$draft, $cancelled] as $order) {
            $this->assertSame('payment_not_allowed', $this->reasonOf(fn () => $this->recordPaymentForTest($order, '10.00', null, '2026-10-15', $this->pdf())));
        }

        $this->assertSame(0, $this->rowCount());
        $this->assertSame([], $this->storedFiles());
    }

    public function test_py3_terbit_in_progress_completed_and_closed_orders_accept_payments(): void
    {
        foreach ([PurchaseOrderStatus::Terbit, PurchaseOrderStatus::DalamPengerjaan, PurchaseOrderStatus::Selesai, PurchaseOrderStatus::Ditutup] as $status) {
            $order = $this->makeActivePo([$this->poAsset()], $status);
            $this->assertSame($status, $order->fresh()->status);

            $this->recordPaymentForTest($order, '10.00');

            $this->assertSame(1, $this->rowCount($order), $status->value);
        }
    }

    public function test_py4_overpayment_is_refused_with_the_remaining_balance_then_the_exact_remainder_is_accepted(): void
    {
        $order = $this->termsOrder();
        $this->recordPaymentForTest($order, '600.00');

        try {
            $this->recordPaymentForTest($order, '400.01', null, '2026-10-15', null, 'catatan rahasia');
            $this->fail('Lebih bayar harus ditolak.');
        } catch (PurchaseOrderPaymentException $e) {
            $this->assertSame('overpayment', $e->reason);
            $this->assertStringContainsString('Rp 400.', $e->userMessage());
            $this->assertStringNotContainsString('400', $e->getMessage(), 'Nominal tidak masuk pesan log.');
            $this->assertSame('400.00', $e->remaining);
        }

        $this->assertSame(1, $this->rowCount($order));
        $this->recordPaymentForTest($order, '400.00');
        $this->assertSame('1000.00', $this->paidOf($order));
        $this->assertSame(PurchaseOrderPaymentStatus::Lunas, PurchaseOrderPaymentState::evaluateEntries(PurchaseOrderStatus::Terbit, '1000.00', PurchaseOrderPaymentState::entriesFor($order->id)));
    }

    public function test_py5_cent_precision_is_exact(): void
    {
        $order = $this->termsOrder();

        foreach (['0.10', '0.20', '999.70'] as $amount) {
            $this->recordPaymentForTest($order, $amount);
        }

        $this->assertSame('1000.00', $this->paidOf($order));
        $this->assertSame(PurchaseOrderPaymentStatus::Lunas, PurchaseOrderPaymentState::evaluateEntries(PurchaseOrderStatus::Terbit, '1000.00', PurchaseOrderPaymentState::entriesFor($order->id)));
        $this->assertSame('overpayment', $this->reasonOf(fn () => $this->recordPaymentForTest($order, '0.01')));
    }

    public function test_py5_sums_beyond_fourteen_significant_digits_stay_exact(): void
    {
        $order = $this->termsOrder(['999999999999.99', '999999999999.99', '0.02']);

        $this->recordPaymentForTest($order, '999999999999.99');
        $this->recordPaymentForTest($order, '999999999999.99');
        $this->assertSame('1999999999999.98', $this->paidOf($order), 'Float sudah menjadi 2.0E+12 pada tahap ini.');
        $this->assertSame('overpayment', $this->reasonOf(fn () => $this->recordPaymentForTest($order, '0.03')));
        $this->recordPaymentForTest($order, '0.02');

        $this->assertSame('2000000000000.00', $this->paidOf($order));
        $this->assertSame(PurchaseOrderPaymentStatus::Lunas, PurchaseOrderPaymentState::evaluateEntries(PurchaseOrderStatus::Terbit, '2000000000000.00', PurchaseOrderPaymentState::entriesFor($order->id)));
    }

    public function test_py6_the_payment_date_is_bounded_by_today_in_wib_not_utc(): void
    {
        $order = $this->termsOrder();
        $this->travelTo(CarbonImmutable::parse('2026-11-18 20:00:00', 'UTC'));

        $this->recordPaymentForTest($order, '1.00', null, '2026-11-19');
        $this->assertSame(1, $this->rowCount($order), '2026-11-19 sudah hari ini di WIB walau UTC masih 18 November.');

        foreach (['2026-11-20', '1999-12-31', '2026-02-30', '2026-1-5', '15-10-2026', '', ' 2026-11-19'] as $bad) {
            $this->assertSame('paid_on_invalid', $this->reasonOf(fn () => $this->recordPaymentForTest($order, '1.00', null, $bad)), $bad);
        }

        $this->assertSame(1, $this->rowCount($order));
    }

    public function test_py7_the_invoice_is_stored_at_the_payment_path_of_the_order(): void
    {
        $order = $this->termsOrder();

        $payment = $this->recordPaymentForTest($order, '10.00', null, '2026-10-15', $this->pdf());

        $this->assertMatchesRegularExpression('#^purchase-orders/'.$this->tenant->id.'/'.$order->id.'/payments/[0-9a-f-]{36}\.pdf$#', $payment->invoice_path);
        $this->assertTrue(Storage::disk(PurchaseOrderFiles::disk())->exists($payment->invoice_path));
        $this->assertTrue(PurchaseOrderFiles::belongsToOrderKind($payment->invoice_path, $this->tenant->id, $order->id, 'payment'));
        $this->assertFalse(PurchaseOrderFiles::belongsToOrderKind($payment->invoice_path, $this->tenant->id, $order->id, 'signed'));
        $this->assertFalse(PurchaseOrderFiles::belongsToOrderKind($payment->invoice_path, $this->tenant->id, $order->id, 'confirmation'));
    }

    public function test_py8_the_invoice_is_discarded_inside_the_gate_when_the_payment_is_refused(): void
    {
        $order = $this->termsOrder();
        $draft = $this->makeDraft([$this->poAsset()]);

        $this->assertSame('overpayment', $this->reasonOf(fn () => $this->recordPaymentForTest($order, '1000.01', null, '2026-10-15', $this->pdf())));
        $this->assertSame('stale_payments', $this->reasonOf(fn () => $this->paymentRecorder()->record($order, ['amount' => '1.00', 'paid_on' => '2026-10-15'], $this->pdf(), 7, $this->poUser('bendahara'))));
        $this->assertSame('payment_not_allowed', $this->reasonOf(fn () => $this->recordPaymentForTest($draft, '1.00', null, '2026-10-15', $this->pdf())));

        $this->assertSame([], $this->storedFiles());
        $this->assertSame(0, $this->rowCount());
    }

    public function test_py9_a_stale_entry_count_writes_nothing(): void
    {
        $order = $this->termsOrder();
        $this->recordPaymentForTest($order, '100.00');

        $this->assertSame('stale_payments', $this->reasonOf(fn () => $this->paymentRecorder()->record($order, ['amount' => '1.00', 'paid_on' => '2026-10-15'], null, 0, $this->poUser('bendahara'))));
        $this->assertSame(1, $this->rowCount($order));
    }

    public function test_py10_a_void_adds_one_row_leaves_the_origin_untouched_and_drops_the_paid_total(): void
    {
        $order = $this->termsOrder();
        $payment = $this->recordPaymentForTest($order, '600.00');
        $origin = DB::table('purchase_order_payments')->where('id', $payment->id)->first();
        $user = $this->poUser('bendahara');

        $void = $this->voidPaymentForTest($order, $payment, '  Salah nominal  ', $user);

        $this->assertSame($payment->id, $void->voids_payment_id);
        $this->assertNull($void->amount);
        $this->assertNull($void->paid_on);
        $this->assertNull($void->invoice_path);
        $this->assertSame('Salah nominal', $void->note);
        $this->assertSame($user->id, $void->created_by);
        $this->assertEquals($origin, DB::table('purchase_order_payments')->where('id', $payment->id)->first(), 'Baris asal tidak berubah sedikit pun.');
        $this->assertSame('0.00', $this->paidOf($order));
        $this->assertSame(PurchaseOrderPaymentStatus::BelumDibayar, PurchaseOrderPaymentState::evaluateEntries(PurchaseOrderStatus::Terbit, '1000.00', PurchaseOrderPaymentState::entriesFor($order->id)));
        $this->assertSame(2, $this->rowCount($order));
    }

    public function test_py11_a_payment_is_voided_at_most_once_and_a_void_row_is_not_voidable(): void
    {
        $order = $this->termsOrder();
        $payment = $this->recordPaymentForTest($order, '600.00');
        $void = $this->voidPaymentForTest($order, $payment);

        $this->assertSame('already_voided', $this->reasonOf(fn () => $this->voidPaymentForTest($order, $payment)));
        $this->assertSame('not_voidable', $this->reasonOf(fn () => $this->voidPaymentForTest($order, $void)));
        $this->assertSame(2, $this->rowCount($order));
    }

    public function test_py12_the_void_reason_is_required_trimmed_and_counted_in_characters_with_no_query_on_failure(): void
    {
        $order = $this->termsOrder();
        $payment = $this->recordPaymentForTest($order, '600.00');
        $user = $this->poUser('bendahara');
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });

        foreach (['' => 'void_reason_required', '   ' => 'void_reason_required', str_repeat('a', 1001) => 'void_reason_too_long'] as $reason => $expected) {
            $queries = 0;
            $this->assertSame($expected, $this->reasonOf(fn () => $this->paymentRecorder()->void($order, $payment->id, (string) $reason, 1, $user)));
            $this->assertSame(0, $queries, 'Penolakan isian tanpa kueri.');
        }

        $this->assertSame(1, $this->rowCount($order));

        $this->voidPaymentForTest($order, $payment, str_repeat('é', 1000));
        $this->assertSame(2, $this->rowCount($order), '1000 karakter multibita lolos (mb_strlen, bukan strlen).');
    }

    public function test_py13_after_a_void_the_whole_total_can_be_paid_again(): void
    {
        $order = $this->termsOrder();
        $payment = $this->recordPaymentForTest($order, '1000.00');
        $this->assertSame('overpayment', $this->reasonOf(fn () => $this->recordPaymentForTest($order, '0.01')));

        $this->voidPaymentForTest($order, $payment);
        $this->recordPaymentForTest($order, '1000.00');

        $this->assertSame('1000.00', $this->paidOf($order));
        $this->assertSame(PurchaseOrderPaymentStatus::Lunas, PurchaseOrderPaymentState::evaluateEntries(PurchaseOrderStatus::Terbit, '1000.00', PurchaseOrderPaymentState::entriesFor($order->id)));
    }

    public function test_py14_rows_can_only_be_added_never_changed_or_removed(): void
    {
        $order = $this->termsOrder();
        $payment = $this->recordPaymentForTest($order, '600.00');
        $void = $this->voidPaymentForTest($order, $payment);

        $attempts = [
            'update instans' => fn () => $payment->update(['note' => 'ubah']),
            'delete instans' => fn () => $payment->delete(),
            'forceDelete instans' => fn () => $void->forceDelete(),
            'update builder' => fn () => PurchaseOrderPayment::query()->update(['note' => 'x']),
            'delete builder' => fn () => PurchaseOrderPayment::query()->delete(),
            'update lewat relasi' => fn () => $order->payments()->update(['note' => 'x']),
            'delete lewat relasi' => fn () => $order->payments()->delete(),
            'increment builder' => fn () => PurchaseOrderPayment::query()->increment('amount', 1),
        ];

        foreach ($attempts as $label => $attempt) {
            try {
                $attempt();
                $this->fail("Seharusnya AppendOnlyRecordException: {$label}");
            } catch (AppendOnlyRecordException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(2, $this->rowCount($order));
        $this->assertSame('600.00', PurchaseOrderPayment::query()->findOrFail($payment->id)->amount);
    }

    public function test_py15_an_order_of_another_tenant_is_not_found_and_nothing_is_stored(): void
    {
        $order = $this->termsOrder();
        $user = $this->poUser('bendahara');
        $spy = new class extends PurchaseOrderFiles
        {
            public int $stored = 0;

            public function storePayment(UploadedFile $file, string $tenantId, string $orderId): string
            {
                $this->stored++;

                return parent::storePayment($file, $tenantId, $orderId);
            }
        };
        app()->instance(PurchaseOrderFiles::class, $spy);
        app(TenantContext::class)->set($this->other, remember: false);

        try {
            $this->paymentRecorder()->record($order, ['amount' => '1.00', 'paid_on' => '2026-10-15'], $this->pdf(), 0, $user);
            $this->fail('PO tenant lain harus tidak ditemukan.');
        } catch (ModelNotFoundException) {
            $this->addToAssertionCount(1);
        }

        app(TenantContext::class)->set($this->tenant, remember: false);
        $this->assertSame(0, $spy->stored, 'Berkas tidak pernah ditulis (pra-cek tenant sebelum penyimpanan).');
        $this->assertSame(0, $this->rowCount());
        $this->assertSame([], $this->storedFiles());
    }

    public function test_py16_the_model_refuses_rows_of_the_wrong_tenant_shape_or_target(): void
    {
        $order = $this->termsOrder();
        $second = $this->termsOrder();
        $payment = $this->recordPaymentForTest($order, '1.00');
        $secondPayment = $this->recordPaymentForTest($second, '1.00');
        $void = $this->voidPaymentForTest($order, $payment);
        $user = $this->poUser('bendahara');
        $count = $this->rowCount();

        $base = ['purchase_order_id' => $order->id, 'created_by' => $user->id, 'tenant_id' => $this->tenant->id];
        $cases = [
            'tenant beda' => [...$base, 'tenant_id' => $this->other->id, 'paid_on' => '2026-10-15', 'amount' => '1.00'],
            'campuran: nominal + penunjuk' => [...$base, 'voids_payment_id' => $secondPayment->id, 'amount' => '1.00', 'note' => 'x'],
            'pembatalan menunjuk baris pembatalan' => [...$base, 'voids_payment_id' => $void->id, 'note' => 'x'],
            'pembatalan menunjuk pembayaran PO lain' => [...$base, 'voids_payment_id' => $secondPayment->id, 'note' => 'x'],
            'pembatalan tanpa alasan' => [...$base, 'voids_payment_id' => $payment->id, 'note' => '  '],
            'PO fiktif' => [...$base, 'purchase_order_id' => (string) Str::uuid(), 'paid_on' => '2026-10-15', 'amount' => '1.00'],
            'pembayaran tanpa nominal' => [...$base, 'paid_on' => '2026-10-15'],
            'pembayaran nominal nol' => [...$base, 'paid_on' => '2026-10-15', 'amount' => '0.00'],
            'pembayaran tanpa tanggal' => [...$base, 'amount' => '1.00'],
        ];

        foreach ($cases as $label => $attributes) {
            try {
                (new PurchaseOrderPayment)->forceFill($attributes)->save();
                $this->fail("Seharusnya ditolak model: {$label}");
            } catch (PurchaseOrderPaymentException $e) {
                $this->assertNull($e->reason, $label.': galat penjaga, bukan penolakan pengguna.');
            }
        }

        $this->assertSame($count, $this->rowCount());
    }

    public function test_py17_a_payment_never_touches_assets_maintenance_or_book_values(): void
    {
        $order = $this->termsOrder();
        $snapshot = fn (): array => [
            DB::table('assets')->orderBy('id')->get()->toJson(),
            DB::table('asset_maintenances')->orderBy('id')->get()->toJson(),
            DB::table('purchase_order_items')->orderBy('id')->get()->toJson(),
        ];
        $before = $snapshot();

        $payment = $this->recordPaymentForTest($order, '600.00');
        $this->voidPaymentForTest($order, $payment);
        $this->recordPaymentForTest($order, '1000.00');

        $this->assertSame($before, $snapshot());
        $this->assertFalse(Schema::hasTable('asset_depreciations'), 'Penyusutan baru lahir di Fase 9 (BR-150, G-197).');
    }

    public function test_py18_a_payment_can_still_be_voided_after_the_order_is_cancelled(): void
    {
        $order = $this->termsOrder();
        $payment = $this->recordPaymentForTest($order, '600.00');
        app(PurchaseOrderLifecycle::class)->cancel($order, 'Batal uji', $order->fresh()->revision, $this->poUser());
        $this->assertSame(PurchaseOrderStatus::Dibatalkan, $order->fresh()->status);

        $this->assertSame('payment_not_allowed', $this->reasonOf(fn () => $this->recordPaymentForTest($order, '1.00')));
        $void = $this->voidPaymentForTest($order, $payment);

        $this->assertSame($payment->id, $void->voids_payment_id);
        $this->assertSame('0.00', $this->paidOf($order));
    }

    public function test_py18_a_draft_order_has_nothing_to_void(): void
    {
        $order = $this->termsOrder();
        $payment = $this->recordPaymentForTest($order, '600.00');
        DB::table('purchase_orders')->where('id', $order->id)->update(['status' => 'draft']);

        $this->assertSame('payment_not_allowed', $this->reasonOf(fn () => $this->voidPaymentForTest($order, $payment)));
    }

    public function test_py19_the_entry_count_includes_void_rows(): void
    {
        $order = $this->termsOrder();
        $payment = $this->recordPaymentForTest($order, '100.00');
        $this->voidPaymentForTest($order, $payment);
        $user = $this->poUser('bendahara');

        $this->assertSame(2, $this->entryCountOf($order));
        $this->assertSame('stale_payments', $this->reasonOf(fn () => $this->paymentRecorder()->record($order, ['amount' => '1.00', 'paid_on' => '2026-10-15'], null, 1, $user)));
        $this->paymentRecorder()->record($order, ['amount' => '1.00', 'paid_on' => '2026-10-15'], null, 2, $user);
        $this->assertSame(3, $this->rowCount($order));
    }

    public function test_py22_a_unique_violation_on_the_void_link_is_answered_already_voided_and_any_other_one_is_rethrown(): void
    {
        $order = $this->termsOrder();
        $payment = $this->recordPaymentForTest($order, '600.00');
        $user = $this->poUser('bendahara');
        $duplicate = fn (): array => ['id' => (string) Str::uuid(), 'tenant_id' => $this->tenant->id, 'purchase_order_id' => $order->id, 'voids_payment_id' => $payment->id, 'note' => 'ganda', 'created_by' => $user->id, 'created_at' => now()];

        // Pembatalan lain "menyela" tepat sebelum INSERT model (pemeriksaan exists() sudah lewat): satu-satunya yang menahan ialah UNIQUE.
        Event::listen('eloquent.creating: '.PurchaseOrderPayment::class, function (PurchaseOrderPayment $row) use ($duplicate): void {
            if ($row->voids_payment_id !== null) {
                DB::table('purchase_order_payments')->insert($duplicate());
            }
        });

        $this->assertSame('already_voided', $this->reasonOf(fn () => $this->voidPaymentForTest($order, $payment)));
        $this->assertSame(1, $this->rowCount($order), 'Transaksi digulung seluruhnya (baris penyela ikut): hanya pembayaran asal.');
    }

    public function test_py22_a_unique_violation_of_another_constraint_is_not_mapped(): void
    {
        $order = $this->termsOrder();
        $payment = $this->recordPaymentForTest($order, '600.00');

        Event::listen('eloquent.creating: '.PurchaseOrderPayment::class, function (): void {
            // SQL memuat `voids_payment_id` (setiap INSERT pembayaran memuatnya), tetapi pesan DRIVER menyebut UNIQUE yang lain.
            throw new UniqueConstraintViolationException('sqlite', 'insert into "purchase_order_payments" (purchase_order_payments.voids_payment_id) values (?)', [], new RuntimeException('UNIQUE constraint failed: lain.kolom'));
        });

        $this->expectException(UniqueConstraintViolationException::class);
        $this->voidPaymentForTest($order, $payment);
    }

    public function test_py20_a_void_also_starts_by_locking_the_order(): void
    {
        $order = $this->termsOrder();
        $payment = $this->recordPaymentForTest($order, '600.00');

        $trace = $this->trace(fn () => $this->voidPaymentForTest($order, $payment));

        $this->assertFirstStatementInTransactionLocksTheOrder($trace);
    }
}
