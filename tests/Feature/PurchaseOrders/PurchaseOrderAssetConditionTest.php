<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Exceptions\InterTenantGrantException;
use App\Models\Asset;
use App\Models\PurchaseOrder;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsPurchaseOrders;
use Tests\Concerns\LoadsDeferredInertiaProps;
use Tests\TestCase;

/**
 * Checkpoint 6.5b, commit 2 -- kondisi "Dalam PO Aktif" (BR-170, Q6, Q8) di Daftar Aset, Detail Aset, dan kartu scan:
 * kunci baris ke-16, saringan `condition=in_active_purchase_order` lewat predikat tunggal, tautan PO hanya bagi
 * `maintenance.view`, dan alasan Hibahkan nonaktif. Penanda diisi lewat inti Lifecycle ({@see BuildsPurchaseOrders}),
 * bukan menulis kolom langsung.
 */
class PurchaseOrderAssetConditionTest extends TestCase
{
    use BuildsPurchaseOrders, LoadsDeferredInertiaProps, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
        $this->deferredScreenKeys = ['assets'];
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    /**
     * @return array<string, mixed>
     */
    private function tenantSession(): array
    {
        return [TenantContext::SESSION_KEY => $this->tenant->id];
    }

    /**
     * Aset JP dalam PO aktif (dibuat lewat penulis resmi dengan konteks JP, lalu konteks SY dikembalikan).
     */
    private function activeAssetInOtherTenant(): Asset
    {
        $context = app(TenantContext::class);
        $context->set($this->other, remember: false);

        try {
            $asset = $this->poAsset($this->other);
            $order = $this->poWriter()->create($this->poPayload([$asset]), null, $this->poUser('admin', $this->other));
            $this->probe()->move($order, PurchaseOrderStatus::Terbit, $this->poUser('admin', $this->other));
        } finally {
            $context->set($this->tenant, remember: false);
        }

        return $asset;
    }

    /**
     * @return array{free: Asset, draftOnly: Asset, claimed: Asset, foreign: Asset}
     */
    private function world(): array
    {
        $claimed = $this->poAsset();
        $this->makeActivePo([$claimed]);
        $draftOnly = $this->poAsset();
        $this->makeDraft([$draftOnly]);

        return ['free' => $this->poAsset(), 'draftOnly' => $draftOnly, 'claimed' => $claimed, 'foreign' => $this->activeAssetInOtherTenant()];
    }

    /**
     * P19
     */
    public function test_the_list_row_has_sixteen_keys_and_flags_only_assets_in_an_active_purchase_order(): void
    {
        $assets = $this->world();
        $admin = $this->poUser();

        // Jaga lulus palsu: aset JP benar-benar berpenanda (kalau tidak, isolasi tenant tak terbukti).
        $this->assertNotNull(Asset::query()->withoutGlobalScopes()->findOrFail($assets['foreign']->id)->active_purchase_order_id);

        $screen = $this->loadScreen(route('assets.index'), $admin, $this->tenantSession(), ['assets']);
        $rows = collect($screen['props']['assets']['data'])->keyBy('id');

        foreach ($rows as $row) {
            $this->assertCount(16, $row);
            $this->assertArrayHasKey('in_active_purchase_order', $row);
        }

        $this->assertTrue($rows[$assets['claimed']->id]['in_active_purchase_order']);
        $this->assertFalse($rows[$assets['draftOnly']->id]['in_active_purchase_order'], 'Draft tidak dihitung');
        $this->assertFalse($rows[$assets['free']->id]['in_active_purchase_order']);
        $this->assertArrayNotHasKey($assets['foreign']->id, $rows->all());

        $filtered = $this->loadScreen(route('assets.index', ['condition' => 'in_active_purchase_order']), $admin, $this->tenantSession(), ['assets']);

        $this->assertSame([$assets['claimed']->id], collect($filtered['props']['assets']['data'])->pluck('id')->all());
    }

    /**
     * P20
     */
    public function test_the_list_query_count_does_not_grow_with_the_number_of_flagged_assets(): void
    {
        $this->makeActivePo([$this->poAsset()]);
        $admin = $this->poUser();

        $one = count($this->deferredQueries(route('assets.index'), ['assets'], $admin, $this->tenantSession(), 'assets.data', Asset::query()->count()));

        $many = [];

        foreach (range(1, 9) as $ignored) {
            $many[] = $this->poAsset();
        }

        $this->makeActivePo($many);
        $flagged = Asset::query()->whereNotNull('active_purchase_order_id')->count();
        $this->assertSame(10, $flagged);

        $this->assertSame($one, count($this->deferredQueries(route('assets.index'), ['assets'], $admin, $this->tenantSession(), 'assets.data', Asset::query()->count())));
    }

    /**
     * P21
     */
    public function test_the_detail_shows_the_chip_to_everyone_and_the_purchase_order_link_only_with_maintenance_view(): void
    {
        $assets = $this->world();
        $order = PurchaseOrder::query()->whereKey(Asset::query()->findOrFail($assets['claimed']->id)->active_purchase_order_id)->firstOrFail();

        $this->actingAs($this->poUser('admin'))->withSession($this->tenantSession())
            ->get(route('assets.show', $assets['claimed']->id))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('asset.in_active_purchase_order', true)
                ->where('active_purchase_order', ['id' => $order->id, 'po_number' => $order->po_number])
                ->where('can.edit', true)
                ->where('maintenance_schedule_locked_reason', null)
                ->etc());

        $this->actingAs($this->poUser('auditor'))->withSession($this->tenantSession())
            ->get(route('assets.show', $assets['claimed']->id))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('asset.in_active_purchase_order', true)
                ->where('active_purchase_order', null)
                ->etc());

        $this->actingAs($this->poUser('admin'))->withSession($this->tenantSession())
            ->get(route('assets.show', $assets['draftOnly']->id))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('asset.in_active_purchase_order', false)
                ->where('active_purchase_order', null)
                ->etc());
    }

    /**
     * P22
     */
    public function test_the_scan_card_carries_the_condition_flag(): void
    {
        $assets = $this->world();

        $this->actingAs($this->poUser())->withSession($this->tenantSession())
            ->get(route('scan.assets.show', $assets['claimed']->id))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('result.in_active_purchase_order', true)->etc());

        $this->actingAs($this->poUser())->withSession($this->tenantSession())
            ->get(route('scan.assets.show', $assets['draftOnly']->id))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('result.in_active_purchase_order', false)->etc());
    }

    /**
     * P27
     */
    public function test_grant_is_blocked_with_the_grantor_reason_for_a_claimed_asset_and_a_loaned_asset(): void
    {
        $claimed = $this->poAsset();
        $this->makeActivePo([$claimed]);
        $loaned = $this->poAsset(overrides: ['is_on_loan' => true]);
        $free = $this->poAsset();

        $reasonOf = function (Asset $asset): mixed {
            $reason = null;

            $this->actingAs($this->poUser())->withSession($this->tenantSession())
                ->get(route('assets.show', $asset->id))->assertOk()
                ->assertInertia(function (Assert $page) use (&$reason): void {
                    $this->assertTrue($page->toArray()['props']['can']['grant'], 'Admin wajib berwenang menghibahkan.');
                    $reason = $page->toArray()['props']['grant_blocked_reason'];
                });

            return $reason;
        };

        $this->assertSame(InterTenantGrantException::messageFor(InterTenantGrantException::REASON_IN_ACTIVE_PURCHASE_ORDER), $reasonOf($claimed));
        $this->assertSame(InterTenantGrantException::messageFor(InterTenantGrantException::REASON_ON_LOAN), $reasonOf($loaned));
        $this->assertNull($reasonOf($free));
    }
}
