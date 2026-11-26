<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderPayment;
use App\Support\PurchaseOrders\Payments\PurchaseOrderPaymentPayload;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsPurchaseOrderPayments;
use Tests\Concerns\BuildsPurchaseOrders;
use Tests\Concerns\LoadsDeferredInertiaProps;
use Tests\TestCase;

/**
 * Checkpoint 6.11d (tingkat B), sisi server layar Pembayaran PD1-PD8: payload tab Pembayaran Detail PO, header G06, dan kolom Daftar PO
 * (G03). Semua data lewat penulis dan pintu resmi (6.11c); props dibaca dari respons Inertia nyata. Nilai sengaja berbeda per baris
 * supaya kunci payload tidak lulus palsu pada nilai kosong. Jumlah kueri dibuktikan lewat `DB::listen`.
 */
class PurchaseOrderPaymentScreenTest extends TestCase
{
    use BuildsPurchaseOrderPayments, BuildsPurchaseOrders, LoadsDeferredInertiaProps, RefreshDatabase;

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

    /**
     * @return array<string, mixed>
     */
    private function props(string $role, PurchaseOrder $order): array
    {
        $props = [];

        $this->actingAs($this->poUser($role))->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
            ->get(route('purchase-orders.show', $order))->assertOk()
            ->assertInertia(function (Assert $page) use (&$props): void {
                $props = $page->toArray()['props'];
            });

        return $props;
    }

    /**
     * Jumlah kueri yang menyentuh tabel pembayaran selama `$callback`.
     *
     * @return array{0: int, 1: int} [kueri ke purchase_order_payments, seluruh kueri]
     */
    private function paymentQueryCount(callable $callback): array
    {
        $payments = 0;
        $all = 0;

        DB::listen(function ($query) use (&$payments, &$all): void {
            $all++;

            if (str_contains($query->sql, 'purchase_order_payments')) {
                $payments++;
            }
        });

        $callback();

        return [$payments, $all];
    }

    /**
     * PO Terbit (total 1000.00) dengan tiga entri: A 600.00 (catatan + invoice), B 100.00, dan pembatalan atas B. Terbayar 600.00.
     *
     * @return array{order: PurchaseOrder, a: PurchaseOrderPayment, b: PurchaseOrderPayment, void: PurchaseOrderPayment}
     */
    private function withHistory(): array
    {
        $order = $this->termsOrder();
        $a = $this->recordPaymentForTest($order, '600.00', paidOn: '2026-10-14', invoice: UploadedFile::fake()->create('inv.pdf', 10, 'application/pdf'), note: 'Termin 1');
        $this->travelTo(CarbonImmutable::parse('2026-10-15 04:00:00', 'UTC'));
        $b = $this->recordPaymentForTest($order, '100.00', paidOn: '2026-10-15');
        $this->travelTo(CarbonImmutable::parse('2026-10-15 05:00:00', 'UTC'));
        $void = $this->voidPaymentForTest($order, $b, 'Salah nominal');

        return ['order' => $order, 'a' => $a, 'b' => $b, 'void' => $void];
    }

    // PD1 --------------------------------------------------------------------------------------------------------------

    public function test_pd1_the_payload_has_exactly_the_whitelisted_keys_per_role_and_the_real_numbers(): void
    {
        ['order' => $order, 'a' => $a, 'b' => $b, 'void' => $void] = $this->withHistory();

        $payments = $this->props('bendahara', $order)['payments'];

        $this->assertSame(['status', 'total_value', 'paid_total', 'remaining', 'entries', 'expected_entry_count', 'can', 'record_blocked_reason', 'limits'], array_keys($payments));
        $this->assertSame('dibayar_sebagian', $payments['status']);
        $this->assertSame('1000.00', $payments['total_value']);
        $this->assertSame('600.00', $payments['paid_total']);
        $this->assertSame('400.00', $payments['remaining']);
        $this->assertSame(3, $payments['expected_entry_count']);
        $this->assertSame(['record' => true, 'void' => true], $payments['can']);
        $this->assertNull($payments['record_blocked_reason']);
        $this->assertSame(['note_max', 'invoice_max_kb', 'invoice_extensions'], array_keys($payments['limits']));
        $this->assertSame(1000, $payments['limits']['note_max']);
        $this->assertSame((int) config('inventory.purchase_order_signed.max_kb'), $payments['limits']['invoice_max_kb']);
        $this->assertSame(array_values((array) config('inventory.purchase_order_signed.extensions')), $payments['limits']['invoice_extensions']);

        $this->assertCount(3, $payments['entries']);
        foreach ($payments['entries'] as $entry) {
            $this->assertSame(['id', 'kind', 'paid_on', 'amount', 'note', 'has_invoice', 'invoice_url', 'voided', 'voided_note', 'voids_entry_id', 'created_by_name', 'created_at', 'can_void'], array_keys($entry));
            $this->assertNotNull($entry['created_by_name']);
        }

        $byId = array_column($payments['entries'], null, 'id');
        $this->assertSame(['payment', '2026-10-14', '600.00', 'Termin 1', true, false, null], [$byId[$a->id]['kind'], $byId[$a->id]['paid_on'], $byId[$a->id]['amount'], $byId[$a->id]['note'], $byId[$a->id]['has_invoice'], $byId[$a->id]['voided'], $byId[$a->id]['voids_entry_id']]);
        $this->assertSame(route('purchase-orders.payments.invoice', [$order, $a], absolute: false), $byId[$a->id]['invoice_url']);
        $this->assertSame(['payment', '100.00', true, 'Salah nominal', false], [$byId[$b->id]['kind'], $byId[$b->id]['amount'], $byId[$b->id]['voided'], $byId[$b->id]['voided_note'], $byId[$b->id]['has_invoice']]);
        $this->assertNull($byId[$b->id]['invoice_url']);
        $this->assertSame(['void', null, null, 'Salah nominal', $b->id, false], [$byId[$void->id]['kind'], $byId[$void->id]['paid_on'], $byId[$void->id]['amount'], $byId[$void->id]['note'], $byId[$void->id]['voids_entry_id'], $byId[$void->id]['has_invoice']]);

        $props = $this->props('bendahara', $order);
        $this->assertContains('payments', $props['tabs']);
        $this->assertSame('dibayar_sebagian', $props['purchase_order']['payment_status']);
    }

    public function test_pd1_sarpras_and_sekretariat_may_view_but_not_write_and_receive_no_limits(): void
    {
        ['order' => $order] = $this->withHistory();

        foreach (['sarpras', 'sekretariat'] as $role) {
            $props = $this->props($role, $order);
            $payments = $props['payments'];

            $this->assertContains('payments', $props['tabs'], $role);
            $this->assertSame(['record' => false, 'void' => false], $payments['can'], $role);
            $this->assertNull($payments['limits'], $role);
            $this->assertNull($payments['record_blocked_reason'], $role);
            $this->assertCount(3, $payments['entries'], $role);
            $this->assertSame([false, false, false], array_column($payments['entries'], 'can_void'), $role);
            $this->assertSame('600.00', $payments['paid_total'], $role);
            $this->assertSame('dibayar_sebagian', $props['purchase_order']['payment_status'], $role);
        }
    }

    public function test_pd1_romo_gets_null_payments_without_a_tab_header_status_or_any_payment_table_query_and_the_auditor_gets_null_too(): void
    {
        ['order' => $order] = $this->withHistory();

        $props = [];
        [$paymentQueries] = $this->paymentQueryCount(function () use (&$props, $order): void {
            $props = $this->props('romo', $order);
        });

        $this->assertNull($props['payments']);
        $this->assertNotContains('payments', $props['tabs']);
        $this->assertArrayNotHasKey('payment_status', $props['purchase_order']);
        $this->assertSame(0, $paymentQueries, 'Bukan pemegang viewPayments: nol kueri ke purchase_order_payments.');

        // Auditor tidak memegang maintenance.view: layar PO 403; payload (jalur lain) tetap null tanpa kueri.
        $auditor = $this->poUser('auditor');
        $this->actingAs($auditor)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])->get(route('purchase-orders.show', $order))->assertForbidden();

        $result = 'belum';
        [$auditorQueries] = $this->paymentQueryCount(function () use (&$result, $auditor, $order): void {
            $result = app(PurchaseOrderPaymentPayload::class)->for($auditor, $order->load('items'));
        });
        $this->assertNull($result);
        $this->assertSame(0, $auditorQueries);

        $statusQueries = $this->paymentQueryCount(fn () => $this->assertNull(app(PurchaseOrderPaymentPayload::class)->statusesFor($auditor, [$order->load('items')])));
        $this->assertSame(0, $statusQueries[0]);
    }

    // PD2 --------------------------------------------------------------------------------------------------------------

    public function test_pd2_entries_are_ordered_newest_first_then_by_id_descending_and_remaining_follows_the_voids(): void
    {
        ['order' => $order, 'a' => $a, 'b' => $b, 'void' => $void] = $this->withHistory();

        $payments = $this->props('bendahara', $order)['payments'];

        $this->assertSame([$void->id, $b->id, $a->id], array_column($payments['entries'], 'id'));
        $this->assertSame('400.00', $payments['remaining']);

        // Satu instan: urutan jatuh ke id menurun (UUID v7 naik menurut waktu pembuatan).
        $order2 = $this->termsOrder();
        $first = $this->recordPaymentForTest($order2, '10.00');
        $second = $this->recordPaymentForTest($order2, '20.00');
        $third = $this->recordPaymentForTest($order2, '30.00');
        $this->assertSame([$first->created_at->getTimestamp()], array_unique([$first->created_at->getTimestamp(), $second->created_at->getTimestamp(), $third->created_at->getTimestamp()]));

        $ids = array_column($this->props('bendahara', $order2)['payments']['entries'], 'id');
        $expected = [$first->id, $second->id, $third->id];
        rsort($expected, SORT_STRING);
        $this->assertSame($expected, $ids);

        // Dibayar penuh: sisa 0.00 dan status Lunas; terbayar 1000.00.
        $order3 = $this->termsOrder();
        $this->recordPaymentForTest($order3, '1000.00');
        $full = $this->props('bendahara', $order3)['payments'];
        $this->assertSame(['lunas', '1000.00', '0.00'], [$full['status'], $full['paid_total'], $full['remaining']]);

        // Belum ada pembayaran: Belum Dibayar, sisa penuh, hitungan 0.
        $empty = $this->props('bendahara', $this->termsOrder())['payments'];
        $this->assertSame(['belum_dibayar', '0.00', '1000.00', 0, []], [$empty['status'], $empty['paid_total'], $empty['remaining'], $empty['expected_entry_count'], $empty['entries']]);
    }

    // PD3 --------------------------------------------------------------------------------------------------------------

    public function test_pd3_the_record_blocked_reason_is_text_for_draft_and_cancelled_and_null_when_recordable(): void
    {
        $text = __('ui.purchase_order_payment.flash.payment_not_allowed');

        $draft = $this->makeDraft([$this->poAsset()]);
        $payments = $this->props('bendahara', $draft)['payments'];
        $this->assertSame($text, $payments['record_blocked_reason']);
        $this->assertSame(['record' => false, 'void' => false], $payments['can']);
        $this->assertNull($payments['limits']);
        $this->assertNull($payments['status']);

        // Bukan pemegang pencatatan (Sarpras): tidak ada alasan terhalang di Draft (alasan hanya untuk yang berwenang mencatat).
        $viewer = $this->props('sarpras', $draft)['payments'];
        $this->assertNull($viewer['record_blocked_reason']);
        $this->assertSame(['record' => false, 'void' => false], $viewer['can']);

        $cancelled = $this->termsOrder();
        $this->recordPaymentForTest($cancelled, '250.00');
        app(PurchaseOrderLifecycle::class)->cancel($cancelled, 'Batal uji', $cancelled->fresh()->revision, $this->poUser());
        $this->assertSame(PurchaseOrderStatus::Dibatalkan, $cancelled->fresh()->status);
        $payments = $this->props('bendahara', $cancelled->fresh())['payments'];
        $this->assertSame($text, $payments['record_blocked_reason']);
        // Koreksi tetap boleh pada PO Dibatalkan (Q-H1 = A); status pembayaran tetap tampil karena sudah ada pembayaran (DA-6.11c-7).
        $this->assertSame(['record' => false, 'void' => true], $payments['can']);
        $this->assertSame('dibayar_sebagian', $payments['status']);
        $this->assertTrue($payments['entries'][0]['can_void']);
        // MINOR-2: batas catatan juga dikirim bagi yang boleh membatalkan (dialog Batalkan memakai note_max), walau tidak boleh mencatat.
        $this->assertSame(1000, $payments['limits']['note_max']);

        $cancelledEmpty = $this->makeDraft([$this->poAsset()]);
        app(PurchaseOrderLifecycle::class)->cancel($cancelledEmpty, 'Batal uji', $cancelledEmpty->revision, $this->poUser());
        $this->assertNull($this->props('bendahara', $cancelledEmpty->fresh())['payments']['status']);

        foreach ([PurchaseOrderStatus::Terbit, PurchaseOrderStatus::DalamPengerjaan, PurchaseOrderStatus::Selesai] as $status) {
            $order = $this->makeActivePo([$this->poAsset()], $status);
            $payments = $this->props('bendahara', $order)['payments'];
            $this->assertNull($payments['record_blocked_reason'], $status->value);
            $this->assertTrue($payments['can']['record'], $status->value);
            $this->assertNotNull($payments['limits'], $status->value);
        }
    }

    // PD4 --------------------------------------------------------------------------------------------------------------

    public function test_pd4_can_void_is_false_on_the_void_row_and_on_an_already_voided_row_and_true_only_on_a_live_payment(): void
    {
        ['order' => $order, 'a' => $a, 'b' => $b, 'void' => $void] = $this->withHistory();

        $entries = array_column($this->props('bendahara', $order)['payments']['entries'], null, 'id');

        $this->assertTrue($entries[$a->id]['can_void'], 'Pembayaran hidup.');
        $this->assertFalse($entries[$b->id]['can_void'], 'Sudah dibatalkan.');
        $this->assertFalse($entries[$void->id]['can_void'], 'Baris pembatalan.');

        // Draft: koreksi dilarang untuk semua baris (tidak ada baris; peran pemegang tetap can.void false).
        $draft = $this->makeDraft([$this->poAsset()]);
        $this->assertSame([], $this->props('bendahara', $draft)['payments']['entries']);
    }

    // PD5 --------------------------------------------------------------------------------------------------------------

    public function test_pd5_the_po_list_runs_exactly_one_payment_query_for_the_whole_page_and_the_same_number_of_queries_for_one_or_twenty_five_orders(): void
    {
        $bendahara = $this->poUser('bendahara');
        $session = [TenantContext::SESSION_KEY => $this->tenant->id];
        $this->makeOrderWithPayment('100.00');

        $measure = function () use ($bendahara, $session): array {
            $rows = [];
            $counts = $this->paymentQueryCount(function () use ($bendahara, $session, &$rows): void {
                $screen = $this->loadScreen(route('purchase-orders.index'), $bendahara, $session, ['purchase_orders']);
                $rows = $screen['props']['purchase_orders']['data'];
            });

            return [$rows, $counts];
        };

        $measure(); // pemanasan: cache kewenangan per proses tidak boleh dihitung sebagai selisih
        [$oneRows, $one] = $measure();
        $this->assertCount(1, $oneRows);
        $this->assertSame(1, $one[0], 'Tepat SATU kueri whereIn pada purchase_order_payments untuk seluruh halaman (hanya permintaan parsial tertunda).');

        for ($i = 1; $i < 25; $i++) {
            $this->makeOrderWithPayment(sprintf('%d.00', 10 + $i));
        }

        [$manyRows, $many] = $measure();
        $this->assertCount(25, $manyRows);
        $this->assertSame($one, $many, 'Jumlah kueri (pembayaran dan seluruhnya) tidak bergantung pada jumlah PO di halaman.');
    }

    private function makeOrderWithPayment(string $amount): PurchaseOrder
    {
        $order = $this->termsOrder(['500.00', '500.00']);
        $this->recordPaymentForTest($order, $amount);

        return $order;
    }

    // PD6 --------------------------------------------------------------------------------------------------------------

    public function test_pd6_the_payment_column_exists_only_for_holders_with_the_right_status_per_row_and_is_absent_for_romo(): void
    {
        $unpaid = $this->termsOrder(['1000.00']);
        $partial = $this->termsOrder(['1000.00']);
        $this->recordPaymentForTest($partial, '400.00');
        $paid = $this->termsOrder(['1000.00']);
        $this->recordPaymentForTest($paid, '1000.00');
        $draft = $this->makeDraft([$this->poAsset()]);
        $session = [TenantContext::SESSION_KEY => $this->tenant->id];

        $screen = $this->loadScreen(route('purchase-orders.index'), $this->poUser('bendahara'), $session, ['purchase_orders']);
        $rows = array_column($screen['props']['purchase_orders']['data'], null, 'id');

        $this->assertSame(['belum_dibayar', 'dibayar_sebagian', 'lunas', null], [$rows[$unpaid->id]['payment_status'], $rows[$partial->id]['payment_status'], $rows[$paid->id]['payment_status'], $rows[$draft->id]['payment_status']]);

        foreach (['sarpras', 'sekretariat'] as $role) {
            $viewer = $this->loadScreen(route('purchase-orders.index'), $this->poUser($role), $session, ['purchase_orders']);
            $this->assertArrayHasKey('payment_status', $viewer['props']['purchase_orders']['data'][0], $role);
        }

        $romo = [];
        $romoQueries = $this->paymentQueryCount(function () use ($session, &$romo): void {
            $romo = $this->loadScreen(route('purchase-orders.index'), $this->poUser('romo'), $session, ['purchase_orders']);
        });
        $this->assertCount(4, $romo['props']['purchase_orders']['data']);

        foreach ($romo['props']['purchase_orders']['data'] as $row) {
            $this->assertArrayNotHasKey('payment_status', $row);
        }

        $this->assertSame(0, $romoQueries[0], 'Romo: nol kueri ke purchase_order_payments pada Daftar PO.');
    }

    // PD7 --------------------------------------------------------------------------------------------------------------

    public function test_pd7_the_json_never_carries_a_file_path_or_internal_columns_only_the_server_route_for_the_invoice(): void
    {
        ['order' => $order, 'a' => $a] = $this->withHistory();
        $stored = (string) DB::table('purchase_order_payments')->where('id', $a->id)->value('invoice_path');
        $this->assertStringContainsString('purchase-orders/'.$this->tenant->id, $stored, 'Kontrol positif: jalur berkas memang bentuk ini.');

        $props = $this->props('bendahara', $order);
        $json = (string) json_encode($props, JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('purchase-orders/', $json, 'Kontrol positif: JSON tidak di-escape, jadi pencarian jalur bermakna.');

        $this->assertStringNotContainsString($stored, $json);
        $this->assertStringNotContainsString('purchase-orders/'.$this->tenant->id, $json);
        $this->assertStringNotContainsString('invoice_path', $json);
        $this->assertStringNotContainsString('tenant_id', (string) json_encode($props['payments'], JSON_UNESCAPED_SLASHES));
        $this->assertStringNotContainsString('created_by"', (string) json_encode($props['payments'], JSON_UNESCAPED_SLASHES));
        $this->assertStringNotContainsString('purchase_order_id', (string) json_encode($props['payments'], JSON_UNESCAPED_SLASHES));
        $this->assertStringContainsString(route('purchase-orders.payments.invoice', [$order, $a], absolute: false), $json);
    }

    // PD8 --------------------------------------------------------------------------------------------------------------

    public function test_pd8_the_detail_runs_the_same_payment_queries_regardless_of_the_number_of_entries(): void
    {
        $order = $this->termsOrder(['1000.00']);
        $this->recordPaymentForTest($order, '10.00');

        $props = [];
        $one = $this->paymentQueryCount(function () use (&$props, $order): void {
            $props = $this->props('bendahara', $order);
        });
        $this->assertCount(1, $props['payments']['entries']);

        foreach (range(1, 7) as $i) {
            $this->recordPaymentForTest($order, sprintf('%d.00', $i));
        }

        $many = $this->paymentQueryCount(function () use (&$props, $order): void {
            $props = $this->props('bendahara', $order);
        });
        $this->assertCount(8, $props['payments']['entries']);
        $this->assertSame($one, $many);
        $this->assertSame(1, $many[0], 'Tab memuat entri dengan SATU kueri pada purchase_order_payments.');
    }
}
