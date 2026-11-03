<?php

namespace Tests\Feature\PurchaseOrders;

use App\Contracts\Assets\AssetTransactionConditions;
use App\Exceptions\AssetTransferException;
use App\Models\Asset;
use App\Models\AssetTransfer;
use App\Models\Location;
use App\Models\PurchaseOrder;
use App\Models\Tenant;
use App\Models\TransferReason;
use App\Support\Assets\AssetMover;
use App\Support\Assets\PendingModuleTransactionConditions;
use App\Support\Movements\MovementHistoryQuery;
use App\Support\PurchaseOrders\ActivePurchaseOrderConditions;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Database\Seeders\TenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Checkpoint 6.5a, S11 -- kontrak `AssetTransactionConditions` (G-71, BR-137, K-1): binding menunjuk
 * {@see ActivePurchaseOrderConditions}; jawaban dibaca dari penanda `assets.active_purchase_order_id` di baris yang
 * DIBERIKAN (tanpa kueri tambahan); aset yang dimuat tanpa kolom itu gagal keras (D-5); Periode Stock Opname tetap
 * "modul belum ada" (Fase 7). Pemuat kolom terbatas SCR-F01 (`MovementHistoryQuery`) ikut memuat kolom penanda.
 * Penanda diisi langsung lewat `Asset::unlocking()` HANYA untuk membuktikan jalur baca; larangan tiap penulis
 * (S14) diuji di tahap 2 dengan klaim sungguhan lewat inti Lifecycle.
 */
class ActivePurchaseOrderConditionsTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $sy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([TenantSeeder::class, MasterStatusSeeder::class]);
        $this->sy = Tenant::query()->where('code', 'SY')->firstOrFail();
        app(TenantContext::class)->set($this->sy, remember: false);
    }

    private function mark(Asset $asset): PurchaseOrder
    {
        $order = PurchaseOrder::factory()->create(['tenant_id' => $this->sy->id]);

        Asset::unlocking(['active_purchase_order_id'], function () use ($asset, $order): void {
            $asset->forceFill(['active_purchase_order_id' => $order->id])->save();
        });

        return $order;
    }

    public function test_s11_the_binding_is_the_real_implementation_and_the_audit_period_stays_pending(): void
    {
        $conditions = app(AssetTransactionConditions::class);

        $this->assertInstanceOf(ActivePurchaseOrderConditions::class, $conditions);
        $this->assertSame(
            ActivePurchaseOrderConditions::class,
            (new ReflectionMethod($conditions, 'isInActivePurchaseOrder'))->getDeclaringClass()->getName(),
        );
        // Periode Stock Opname (Fase 7): diwarisi dari kelas sementara, masih "modul belum ada".
        $this->assertSame(
            PendingModuleTransactionConditions::class,
            (new ReflectionMethod($conditions, 'runningAuditPeriodId'))->getDeclaringClass()->getName(),
        );
        $this->assertNull($conditions->runningAuditPeriodId($this->sy->id));
    }

    public function test_s11_an_asset_with_the_marker_is_in_an_active_purchase_order_and_one_without_is_not(): void
    {
        $marked = Asset::factory()->create(['tenant_id' => $this->sy->id]);
        $clean = Asset::factory()->create(['tenant_id' => $this->sy->id]);
        $this->mark($marked);
        $conditions = app(AssetTransactionConditions::class);

        $this->assertTrue($conditions->isInActivePurchaseOrder($marked->fresh()));
        $this->assertFalse($conditions->isInActivePurchaseOrder($clean->fresh()));
    }

    public function test_s11_the_answer_comes_from_the_given_row_without_any_query(): void
    {
        $asset = Asset::factory()->create(['tenant_id' => $this->sy->id]);
        $this->mark($asset);
        $stale = Asset::query()->findOrFail($asset->id);

        // Baris di database dikosongkan; jawaban mengikuti baris yang DIBERIKAN (basi), bukan bacaan baru.
        Asset::unlocking(['active_purchase_order_id'], fn () => Asset::query()->whereKey($asset->id)->update(['active_purchase_order_id' => null]));

        $queries = 0;
        \DB::listen(function () use (&$queries): void {
            $queries++;
        });

        $this->assertTrue(app(AssetTransactionConditions::class)->isInActivePurchaseOrder($stale));
        $this->assertSame(0, $queries, 'Kontrak tidak boleh menjalankan kueri apa pun.');
    }

    public function test_s11_an_asset_loaded_without_the_marker_column_fails_loudly(): void
    {
        $asset = Asset::factory()->create(['tenant_id' => $this->sy->id]);
        $limited = Asset::query()->select(['id', 'tenant_id', 'asset_number'])->findOrFail($asset->id);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('active_purchase_order_id');
        app(AssetTransactionConditions::class)->isInActivePurchaseOrder($limited);
    }

    public function test_s11_a_factory_made_asset_carries_the_marker_attribute_so_the_contract_can_answer(): void
    {
        $asset = Asset::factory()->create(['tenant_id' => $this->sy->id]);

        $this->assertFalse(app(AssetTransactionConditions::class)->isInActivePurchaseOrder($asset));
    }

    public function test_s11_the_blocking_reason_follows_the_marker_through_the_mover(): void
    {
        $asset = Asset::factory()->create(['tenant_id' => $this->sy->id]);
        $mover = app(AssetMover::class);

        $this->assertNull($mover->blockingReason($asset->fresh()), 'Kontrol positif: tanpa penanda tidak ada larangan.');

        $this->mark($asset);
        $this->assertSame(AssetTransferException::REASON_IN_ACTIVE_PURCHASE_ORDER, $mover->blockingReason($asset->fresh()));
    }

    public function test_s11_the_limited_loader_of_the_movement_history_carries_the_marker_column(): void
    {
        $main = Location::factory()->create(['tenant_id' => $this->sy->id]);
        $from = Location::factory()->room($main)->create();
        $to = Location::factory()->room($main)->create();
        $asset = Asset::factory()->create(['tenant_id' => $this->sy->id, 'location_id' => $from->id]);
        $this->mark($asset);
        AssetTransfer::factory()->create([
            'asset_id' => $asset->id,
            'from_location_id' => $from->id,
            'to_location_id' => $to->id,
            'master_transfer_reason_id' => TransferReason::factory()->create(['tenant_id' => $this->sy->id])->id,
        ]);

        $loaded = app(MovementHistoryQuery::class)->paginate([])->getCollection()->sole()->asset;

        $this->assertArrayHasKey('active_purchase_order_id', $loaded->getAttributes(), 'Pemuat kolom terbatas lupa memuat penanda PO aktif.');
        $this->assertSame(
            AssetTransferException::REASON_IN_ACTIVE_PURCHASE_ORDER,
            app(AssetMover::class)->blockingReason($loaded),
        );
    }
}
