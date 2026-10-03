<?php

namespace Tests\Feature\Assets\ChildItems;

use App\Exceptions\TenantContextMissingException;
use App\Models\Asset;
use App\Models\AssetChildItem;
use App\Models\MasterStatus;
use App\Models\MasterUnit;
use App\Models\Tenant;
use App\Support\Assets\PieceCounter;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\PreparesChildItemTests;
use Tests\TestCase;

/**
 * Checkpoint 4.5b -- hitungan per set dan per biji (FR-08, BR-73..BR-75):
 * Benda Sendiri, Wadah/Set, penanda `dihitung_aset_aktif` induk dan komponen,
 * Tipe A tidak dihitung, isolasi tenant, dan kesamaan agregat dengan jumlah
 * per aset.
 */
class PieceCounterTest extends TestCase
{
    use PreparesChildItemTests, RefreshDatabase;

    private MasterUnit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedChildItemWorld();
        $this->unit = MasterUnit::factory()->create();
        app(TenantContext::class)->set($this->tenant);
    }

    /**
     * Kategori, jenis, ruangan, dan divisi dipakai ulang per tenant supaya
     * pabrik tidak menghabiskan kode unik Faker (kode lokasi hanya 10 nilai).
     *
     * @var array<string, array<string, string>>
     */
    private array $shared = [];

    private function parentAsset(string $unitType, string $statusCode = 'BAIK', ?Tenant $tenant = null): Asset
    {
        $tenant ??= $this->tenant;
        $asset = $this->asset(['unit_type' => $unitType, ...($this->shared[$tenant->id] ?? [])], $tenant, $statusCode);
        $this->shared[$tenant->id] ??= $asset->only(['master_category_id', 'master_item_id', 'location_id', 'division_id']);

        return $asset;
    }

    private function part(Asset $asset, int $quantity, string $statusCode = 'BAIK'): AssetChildItem
    {
        return AssetChildItem::factory()->typeB()->create([
            'asset_id' => $asset->id,
            'tenant_id' => $asset->tenant_id,
            'quantity' => $quantity,
            'master_unit_id' => $this->unit->id,
            'master_status_id' => $this->statusOf($statusCode)->id,
        ]);
    }

    private function perAsset(Asset $asset): int
    {
        $asset = Asset::query()->with('status')->findOrFail($asset->id);
        $components = $asset->childItems()->where('type', 'B')->with('status')->get();

        return app(PieceCounter::class)->forAsset($asset, $components);
    }

    /**
     * @return array{sets: int, units: int}
     */
    private function tenantTotals(): array
    {
        return app(PieceCounter::class)->forActiveTenant();
    }

    public function test_a_stand_alone_asset_without_components_counts_one(): void
    {
        $asset = $this->parentAsset(Asset::UNIT_BENDA_SENDIRI);

        $this->assertSame(1, $this->perAsset($asset));
        $this->assertSame(['sets' => 1, 'units' => 1], $this->tenantTotals());
    }

    public function test_a_stand_alone_asset_with_a_component_of_two_counts_three(): void
    {
        $asset = $this->parentAsset(Asset::UNIT_BENDA_SENDIRI);
        $this->part($asset, 2);

        $this->assertSame(3, $this->perAsset($asset));
        $this->assertSame(['sets' => 1, 'units' => 3], $this->tenantTotals());
    }

    public function test_a_container_without_components_counts_zero_pieces_but_one_set(): void
    {
        $asset = $this->parentAsset(Asset::UNIT_WADAH_SET);

        $this->assertSame(0, $this->perAsset($asset));
        $this->assertSame(['sets' => 1, 'units' => 0], $this->tenantTotals());
    }

    public function test_a_container_with_two_and_one_components_counts_three(): void
    {
        $asset = $this->parentAsset(Asset::UNIT_WADAH_SET);
        $this->part($asset, 2);
        $this->part($asset, 1);

        $this->assertSame(3, $this->perAsset($asset));
        $this->assertSame(['sets' => 1, 'units' => 3], $this->tenantTotals());
    }

    public function test_a_component_whose_status_is_not_counted_is_left_out(): void
    {
        $asset = $this->parentAsset(Asset::UNIT_BENDA_SENDIRI);
        $this->part($asset, 2);
        $this->part($asset, 5, 'DIHAPUS');
        $this->part($asset, 4, 'DIHIBAHKAN');

        $this->assertSame(3, $this->perAsset($asset));
        $this->assertSame(['sets' => 1, 'units' => 3], $this->tenantTotals());
    }

    public function test_a_component_in_a_counted_but_locked_status_is_still_counted(): void
    {
        $asset = $this->parentAsset(Asset::UNIT_WADAH_SET);
        $this->part($asset, 2, 'HILANG');
        $this->part($asset, 1, 'DALAM_PROSES_PENGHAPUSAN');

        $this->assertSame(3, $this->perAsset($asset));
        $this->assertSame(['sets' => 1, 'units' => 3], $this->tenantTotals());
    }

    public function test_components_are_not_counted_when_the_parent_is_not_counted(): void
    {
        $dihapus = $this->parentAsset(Asset::UNIT_BENDA_SENDIRI, 'DIHAPUS');
        $this->part($dihapus, 3);
        $dihibahkan = $this->parentAsset(Asset::UNIT_WADAH_SET, 'DIHIBAHKAN');
        $this->part($dihibahkan, 4);

        $this->assertSame(0, $this->perAsset($dihapus));
        $this->assertSame(0, $this->perAsset($dihibahkan));
        $this->assertSame(['sets' => 0, 'units' => 0], $this->tenantTotals());
    }

    public function test_a_counted_parent_in_a_lock_status_still_counts_with_its_components(): void
    {
        $asset = $this->parentAsset(Asset::UNIT_BENDA_SENDIRI, 'HILANG');
        $this->part($asset, 2);

        $this->assertSame(['sets' => 1, 'units' => 3], $this->tenantTotals());
    }

    public function test_the_marker_is_read_from_a_status_even_if_it_was_discarded(): void
    {
        $custom = MasterStatus::factory()->create(['dihitung_aset_aktif' => true]);
        $asset = $this->asset(['unit_type' => Asset::UNIT_BENDA_SENDIRI, 'master_status_id' => $custom->id]);
        $item = $this->part($asset, 2);
        DB::table('asset_child_items')->where('id', $item->id)->update(['master_status_id' => $custom->id]);
        DB::table('master_statuses')->where('id', $custom->id)->update(['deleted_at' => now()]);

        $this->assertSame(['sets' => 1, 'units' => 3], $this->tenantTotals());
        $this->assertSame(3, $this->perAsset($asset));
    }

    public function test_type_a_items_are_never_counted(): void
    {
        $asset = $this->parentAsset(Asset::UNIT_BENDA_SENDIRI);
        AssetChildItem::factory()->typeA()->create(['asset_id' => $asset->id]);

        $this->assertSame(1, $this->perAsset($asset));
        $this->assertSame(['sets' => 1, 'units' => 1], $this->tenantTotals());
    }

    public function test_another_tenant_is_never_counted(): void
    {
        $mine = $this->parentAsset(Asset::UNIT_BENDA_SENDIRI);
        $this->part($mine, 2);

        app(TenantContext::class)->set($this->other);
        $theirs = $this->parentAsset(Asset::UNIT_BENDA_SENDIRI, 'BAIK', $this->other);
        $this->part($theirs, 7);
        $this->parentAsset(Asset::UNIT_WADAH_SET, 'BAIK', $this->other);
        app(TenantContext::class)->set($this->tenant);

        $this->assertSame(['sets' => 1, 'units' => 3], $this->tenantTotals());

        app(TenantContext::class)->set($this->other);
        $this->assertSame(['sets' => 2, 'units' => 8], $this->tenantTotals());
    }

    public function test_a_component_row_with_another_tenant_id_is_never_counted_for_either_tenant(): void
    {
        $mine = $this->parentAsset(Asset::UNIT_BENDA_SENDIRI);
        $stray = $this->part($mine, 9);
        // Baris yang rusak (tenant berbeda dari asetnya) disimulasikan langsung di tabel.
        DB::table('asset_child_items')->where('id', $stray->id)->update(['tenant_id' => $this->other->id]);

        $this->assertSame(['sets' => 1, 'units' => 1], $this->tenantTotals());

        app(TenantContext::class)->set($this->other);
        $this->assertSame(['sets' => 0, 'units' => 0], $this->tenantTotals());
    }

    public function test_it_refuses_to_run_without_an_active_tenant(): void
    {
        app(TenantContext::class)->forget();

        $this->expectException(TenantContextMissingException::class);
        $this->tenantTotals();
    }

    public function test_it_runs_as_one_aggregate_query(): void
    {
        $asset = $this->parentAsset(Asset::UNIT_WADAH_SET);
        $this->part($asset, 2);
        $this->part($asset, 1);

        DB::enableQueryLog();
        $this->tenantTotals();

        $this->assertCount(1, DB::getQueryLog());
    }

    public function test_the_aggregate_equals_the_sum_of_the_per_asset_counts_on_random_data(): void
    {
        $statuses = ['BAIK', 'RUSAK_RINGAN', 'RUSAK_BERAT', 'HILANG', 'DALAM_PROSES_PENGHAPUSAN', 'DIHAPUS', 'DIHIBAHKAN', 'NONAKTIF_DIGANTI'];
        $assets = [];

        for ($i = 0; $i < 12; $i++) {
            $asset = $this->parentAsset(fake()->randomElement([Asset::UNIT_BENDA_SENDIRI, Asset::UNIT_WADAH_SET]), fake()->randomElement($statuses));
            $assets[] = $asset;

            for ($j = fake()->numberBetween(0, 3); $j > 0; $j--) {
                $this->part($asset, fake()->numberBetween(1, 9), fake()->randomElement($statuses));
            }

            if (fake()->boolean()) {
                AssetChildItem::factory()->typeA()->create(['asset_id' => $asset->id]);
            }
        }

        $expectedSets = collect($assets)->filter(fn (Asset $asset): bool => Asset::query()->with('status')->findOrFail($asset->id)->status->dihitung_aset_aktif)->count();
        $expectedUnits = collect($assets)->sum(fn (Asset $asset): int => $this->perAsset($asset));

        $this->assertSame(['sets' => $expectedSets, 'units' => (int) $expectedUnits], $this->tenantTotals());
    }
}
