<?php

namespace Tests\Concerns;

use App\Enums\PurchaseOrderStatus;
use App\Enums\PurchaseOrderType;
use App\Models\Asset;
use App\Models\Partner;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\PurchaseOrders\PurchaseOrderWriter;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\PurchaseOrderLifecycleProbe;
use Tests\Support\PurchaseOrderLifecycleUnguardedProbe;

/**
 * Dunia uji Purchase Order SQLite (checkpoint 6.5a, tahap 2): seed matriks kewenangan sungguhan, dua tenant (SY aktif,
 * JP lain), Mitra Vendor, aset berbagi satu Ruangan/Jenis Barang per tenant (pabrik Ruangan hanya punya 10 kode unik
 * per proses uji), waktu dibekukan (`travelTo`), dan pembangun PO lewat PENULIS RESMI. PO aktif HANYA lewat inti
 * Lifecycle ({@see PurchaseOrderLifecycleProbe}); `statusOnlyForMapTests()` dilarang di test larangan karena tidak
 * mengklaim aset. {@see self::assertPurchaseOrderInvariant()} dipanggil di akhir test yang berklaim: setiap aset
 * bertanda punya TEPAT satu baris `active_asset_id` = id-nya pada PO aktif yang sama, dan sebaliknya.
 */
trait BuildsPurchaseOrders
{
    use PreparesChildItemTests;

    protected Partner $vendor;

    /** @var array<string, Asset> aset dasar per tenant (rujukan dipakai ulang) */
    private array $poBases = [];

    protected function setUpPurchaseOrders(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
        $this->seedChildItemWorld();
        app(TenantContext::class)->set($this->tenant, remember: false);
        $this->travelTo(CarbonImmutable::parse('2026-10-15 03:00:00', 'UTC'));
        $this->vendor = Partner::factory()->create(['role' => Partner::ROLE_VENDOR, 'is_active' => true]);
    }

    protected function tearDownPurchaseOrders(): void
    {
        $this->travelBack();
    }

    protected function poUser(string $roleCode = 'admin', ?Tenant $tenant = null): User
    {
        return $this->userWithRole($tenant ?? $this->tenant, Role::query()->where('code', $roleCode)->firstOrFail());
    }

    /**
     * Aset baru di tenant (status Baik secara bawaan) yang berbagi Ruangan dengan aset dasar tenant itu.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function poAsset(?Tenant $tenant = null, string $statusCode = 'BAIK', array $overrides = []): Asset
    {
        $tenant ??= $this->tenant;
        $base = $this->poBases[$tenant->id] ??= $this->asset([], $tenant);

        return Asset::factory()->create([
            'tenant_id' => $tenant->id,
            'master_category_id' => $base->master_category_id,
            'master_item_id' => $base->master_item_id,
            'location_id' => $base->location_id,
            'division_id' => $base->division_id,
            'master_status_id' => $this->statusOf($statusCode)->id,
            ...$overrides,
        ]);
    }

    /**
     * Isian Draft PO yang sah.
     *
     * @param  list<Asset>  $assets
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function poPayload(array $assets, array $overrides = []): array
    {
        return [
            'po_type' => PurchaseOrderType::Rutin->value,
            'mitra_id' => $this->vendor->id,
            'subject' => 'Perawatan rutin perangkat',
            'note' => null,
            'items' => array_map(fn (Asset $asset): array => ['asset_id' => $asset->id, 'unit_price' => '1500000.00', 'quantity' => 1], $assets),
            ...$overrides,
        ];
    }

    protected function poWriter(): PurchaseOrderWriter
    {
        return app(PurchaseOrderWriter::class);
    }

    protected function probe(): PurchaseOrderLifecycleProbe
    {
        return app(PurchaseOrderLifecycleProbe::class);
    }

    /**
     * Draft Rutin lewat penulis resmi.
     *
     * @param  list<Asset>  $assets
     * @param  array<string, mixed>  $overrides
     */
    protected function makeDraft(array $assets, array $overrides = []): PurchaseOrder
    {
        return $this->poWriter()->create($this->poPayload($assets, $overrides), null, $this->poUser());
    }

    /**
     * PO aktif sungguhan: Draft lalu inti Lifecycle (klaim lengkap).
     *
     * @param  list<Asset>  $assets
     */
    protected function makeActivePo(array $assets, PurchaseOrderStatus $status = PurchaseOrderStatus::Terbit): PurchaseOrder
    {
        $order = $this->makeDraft($assets);

        foreach ([PurchaseOrderStatus::Terbit, PurchaseOrderStatus::DalamPengerjaan, PurchaseOrderStatus::Selesai] as $step) {
            $order = $this->probe()->move($order, $step, $this->poUser());

            if ($step === $status) {
                break;
            }
        }

        return $order;
    }

    /**
     * PO Terbit yang MELEWATI validasi bisnis Terbit (6.6a): hanya untuk keadaan yang tak lagi bisa dicapai lewat pintu
     * resmi, mis. aset yang sudah dipinjam atau punya hibah Diajukan lalu diklaim PO. Lihat
     * {@see PurchaseOrderLifecycleUnguardedProbe}.
     *
     * @param  list<Asset>  $assets
     */
    protected function makeActivePoBypassingIssueGuards(array $assets): PurchaseOrder
    {
        return app(PurchaseOrderLifecycleUnguardedProbe::class)->move($this->makeDraft($assets), PurchaseOrderStatus::Terbit, $this->poUser());
    }

    /**
     * INVARIAN klaim: setiap aset bertanda punya TEPAT satu baris `active_asset_id` = id-nya pada PO yang sama, PO itu
     * aktif; dan setiap baris berklaim menunjuk aset yang bertanda PO-nya dan PO yang aktif. Tidak ada klaim sebagian.
     */
    protected function assertPurchaseOrderInvariant(): void
    {
        $marked = DB::table('assets')->whereNotNull('active_purchase_order_id')->pluck('active_purchase_order_id', 'id')->all();
        $claims = DB::table('purchase_order_items')->whereNotNull('active_asset_id')->get(['purchase_order_id', 'asset_id', 'active_asset_id']);

        $this->assertCount(count($marked), $claims, 'Jumlah aset bertanda harus sama dengan jumlah baris berklaim.');

        foreach ($marked as $assetId => $orderId) {
            $rows = $claims->where('active_asset_id', $assetId);
            $this->assertCount(1, $rows, "Aset {$assetId} bertanda tetapi tidak punya TEPAT satu baris berklaim.");
            $this->assertSame($orderId, $rows->first()->purchase_order_id);
            $this->assertTrue(PurchaseOrderStatus::from((string) DB::table('purchase_orders')->where('id', $orderId)->value('status'))->isActive(), 'PO penanda harus aktif.');
        }

        foreach ($claims as $claim) {
            $this->assertSame($claim->asset_id, $claim->active_asset_id);
            $this->assertSame($claim->purchase_order_id, $marked[$claim->active_asset_id] ?? null, 'Baris berklaim tanpa penanda yang cocok di aset.');
        }

        $this->assertSame(0, PurchaseOrderItem::query()->withoutGlobalScopes()->whereNotNull('active_asset_id')->whereColumn('active_asset_id', '!=', 'asset_id')->count());
    }
}
