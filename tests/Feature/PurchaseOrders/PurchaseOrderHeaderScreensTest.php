<?php

namespace Tests\Feature\PurchaseOrders;

use App\Models\PurchaseOrder;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsPurchaseOrders;
use Tests\Concerns\LoadsDeferredInertiaProps;
use Tests\TestCase;

/**
 * Checkpoint 6.6c-2, P38 sampai P40 -- Perihal dan Rencana Pengerjaan di payload layar: Detail (16 kunci, nilai persis,
 * tanggal `Y-m-d` WIB-agnostik lewat `toDateString()`, null tanpa konversi), form Ubah (tiga kunci baru; Buat tanpa
 * nilai bawaan, Q-5), dan baris Daftar PO. Bentuk daftar kunci persis dijaga juga di `PurchaseOrderScreenTest` (P5, P10).
 */
class PurchaseOrderHeaderScreensTest extends TestCase
{
    use BuildsPurchaseOrders, LoadsDeferredInertiaProps, RefreshDatabase;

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
     * @return array<string, string>
     */
    private function tenantSession(): array
    {
        return [TenantContext::SESSION_KEY => $this->tenant->id];
    }

    /**
     * @return array<string, mixed>
     */
    private function props(string $url): array
    {
        return $this->actingAs($this->poUser())->withSession($this->tenantSession())->get($url)->assertOk()->viewData('page')['props'];
    }

    /**
     * P38.
     */
    public function test_p38_the_detail_carries_18_keys_with_the_subject_and_plain_dates(): void
    {
        $order = $this->makeDraft([$this->poAsset()], ['subject' => 'Perawatan AC', 'planned_start_date' => '2025-12-08', 'planned_end_date' => '2025-12-19']);

        $purchaseOrder = $this->props(route('purchase-orders.show', $order))['purchase_order'];
        $keys = array_keys($purchaseOrder);
        sort($keys);

        // 6.11b: + `has_confirmation_scan` -> 17 kunci; 6.11d: + `payment_status` (pemegang viewPayments) -> 18.
        $this->assertCount(18, $keys);
        $this->assertContains('subject', $keys);
        $this->assertSame(['Perawatan AC', '2025-12-08', '2025-12-19'], [$purchaseOrder['subject'], $purchaseOrder['planned_start_date'], $purchaseOrder['planned_end_date']]);
    }

    public function test_p38_a_legacy_po_carries_null_not_an_empty_string(): void
    {
        $order = $this->makeDraft([$this->poAsset()]);
        DB::table('purchase_orders')->where('id', $order->id)->update(['subject' => null, 'planned_start_date' => null, 'planned_end_date' => null]);

        $purchaseOrder = $this->props(route('purchase-orders.show', $order))['purchase_order'];

        $this->assertNull($purchaseOrder['subject']);
        $this->assertNull($purchaseOrder['planned_start_date']);
        $this->assertNull($purchaseOrder['planned_end_date']);
    }

    /**
     * P39.
     */
    public function test_p39_the_edit_form_carries_the_three_new_keys_and_create_has_no_default(): void
    {
        $order = $this->makeDraft([$this->poAsset()], ['subject' => 'Perihal tersimpan', 'planned_start_date' => '2025-12-08', 'planned_end_date' => '2025-12-19']);

        $purchaseOrder = $this->props(route('purchase-orders.edit', $order))['purchase_order'];
        $this->assertSame(['Perihal tersimpan', '2025-12-08', '2025-12-19'], [$purchaseOrder['subject'], $purchaseOrder['planned_start_date'], $purchaseOrder['planned_end_date']]);

        $create = $this->props(route('purchase-orders.create', 'rutin'));
        $this->assertNull($create['purchase_order'], 'Buat tidak membawa nilai bawaan Perihal (Q-5).');
    }

    public function test_p39_the_edit_form_of_a_legacy_draft_carries_null_for_the_subject(): void
    {
        $order = $this->makeDraft([$this->poAsset()]);
        DB::table('purchase_orders')->where('id', $order->id)->update(['subject' => null]);

        $this->assertNull($this->props(route('purchase-orders.edit', $order))['purchase_order']['subject']);
    }

    /**
     * P40.
     */
    public function test_p40_the_list_row_carries_the_subject(): void
    {
        $this->makeDraft([$this->poAsset()], ['subject' => 'Perihal di daftar']);
        $legacy = $this->makeDraft([$this->poAsset()]);
        DB::table('purchase_orders')->where('id', $legacy->id)->update(['subject' => null]);

        $screen = $this->loadScreen(route('purchase-orders.index'), $this->poUser(), $this->tenantSession(), ['purchase_orders']);
        $subjects = array_column($screen['props']['purchase_orders']['data'], 'subject');

        $this->assertEqualsCanonicalizing(['Perihal di daftar', null], $subjects);
        $this->assertSame(2, PurchaseOrder::query()->count());
    }
}
