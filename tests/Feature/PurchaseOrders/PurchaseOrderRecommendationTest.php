<?php

namespace Tests\Feature\PurchaseOrders;

use App\Models\Asset;
use App\Models\AssetMaintenanceSchedule;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsPurchaseOrders;
use Tests\Concerns\LoadsDeferredInertiaProps;
use Tests\TestCase;

/**
 * Checkpoint 6.5b, commit 5 -- pilih-banyak Rekomendasi Pemeliharaan (SCR-G01) untuk "Buat PO Rutin": setiap baris
 * membawa `asset.in_active_purchase_order` (dari kontrak kondisi, BR-170) dan layar membawa `can.create_po`
 * (wewenang yang sama dengan `purchase-orders.create`).
 */
class PurchaseOrderRecommendationTest extends TestCase
{
    use BuildsPurchaseOrders, LoadsDeferredInertiaProps, RefreshDatabase;

    private const URL = '/maintenance/recommendations';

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
    private function tenantSession(): array
    {
        return [TenantContext::SESSION_KEY => $this->tenant->id];
    }

    private function scheduled(Asset $asset, string $due = '2026-10-15'): AssetMaintenanceSchedule
    {
        return AssetMaintenanceSchedule::factory()->create(['asset_id' => $asset->id, 'next_due_at' => $due]);
    }

    /**
     * P23
     */
    public function test_p23_each_row_tells_whether_the_asset_is_in_an_active_purchase_order(): void
    {
        $claimed = $this->poAsset(overrides: ['asset_number' => 'SY-070-000001-2026']);
        $free = $this->poAsset(overrides: ['asset_number' => 'SY-070-000002-2026']);
        $draftOnly = $this->poAsset(overrides: ['asset_number' => 'SY-070-000003-2026']);
        $this->makeActivePo([$claimed]);
        $this->makeDraft([$draftOnly]);
        foreach ([$claimed, $free, $draftOnly] as $asset) {
            $this->scheduled($asset);
        }

        $screen = $this->loadScreen(self::URL, $this->poUser('admin'), $this->tenantSession(), ['due_this_month', 'overdue']);
        $rows = collect($screen['props']['due_this_month']['data'])->keyBy('asset.asset_number');

        $this->assertSame(['id', 'asset_number', 'name', 'in_active_purchase_order'], array_keys($rows['SY-070-000001-2026']['asset']));
        $this->assertTrue($rows['SY-070-000001-2026']['asset']['in_active_purchase_order']);
        $this->assertFalse($rows['SY-070-000002-2026']['asset']['in_active_purchase_order']);
        // Aset yang hanya ada di Draft belum dihitung (penanda hanya selama PO aktif).
        $this->assertFalse($rows['SY-070-000003-2026']['asset']['in_active_purchase_order']);
    }

    public function test_p23_create_po_follows_the_po_create_and_maintenance_view_pair(): void
    {
        $this->scheduled($this->poAsset());
        $keys = ['due_this_month', 'overdue'];

        $this->assertTrue($this->loadScreen(self::URL, $this->poUser('admin'), $this->tenantSession(), $keys)['props']['can']['create_po']);
        $this->assertFalse($this->loadScreen(self::URL, $this->poUser('bendahara'), $this->tenantSession(), $keys)['props']['can']['create_po']);

        // Peran kustom yang hanya boleh melihat Rekomendasi (maintenance.view) tidak boleh membuat PO.
        $viewOnly = $this->userWithRole($this->tenant, $this->roleWith('lihat_saja', ['maintenance.view', 'asset.view']));
        $this->assertFalse($this->loadScreen(self::URL, $viewOnly, $this->tenantSession(), $keys)['props']['can']['create_po']);
    }

    public function test_the_recommendation_query_count_does_not_grow_with_claimed_assets(): void
    {
        $this->scheduled($this->poAsset());
        $user = $this->poUser('admin');
        $count = function (int $rows) use ($user): int {
            return count($this->deferredQueries(self::URL, ['due_this_month', 'overdue'], $user, $this->tenantSession(), 'due_this_month.data', $rows));
        };

        $one = $count(1);

        foreach (range(1, 5) as $ignored) {
            $asset = $this->poAsset();
            $this->scheduled($asset);
            $this->makeActivePo([$asset]);
        }

        $this->assertSame($one, $count(6));
    }
}
