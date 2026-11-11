<?php

namespace Tests\Feature\Seeders;

use App\Models\Asset;
use App\Models\AssetStatusHistory;
use App\Models\Division;
use App\Models\ImportBatch;
use App\Models\Location;
use App\Models\MasterItem;
use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DevUserSeeder;
use Database\Seeders\DummyAssetSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/**
 * Seeder data dummy aset uji asap (tenant SY, cuplikan Excel pemilik): jumlah
 * mengikuti `database/seeders/data/dummy-assets.php`, pencatatan lewat jalur
 * Impor Excel resmi, idempoten, dan hanya jalan di local/testing.
 */
class DummyAssetSeederTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array<string, mixed>> */
    private array $rows;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rows = require database_path('seeders/data/dummy-assets.php');
    }

    private function seedAll(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DevUserSeeder::class);
        $this->seed(DummyAssetSeeder::class);
    }

    private function syId(): string
    {
        return (string) Tenant::query()->where('code', 'SY')->value('id');
    }

    /**
     * @return Asset|Builder<Asset>
     */
    private function assets(): mixed
    {
        return Asset::query()->withoutGlobalScopes();
    }

    /**
     * Satu kali jalan penuh untuk semua pemeriksaan hasil: pembacaan berkas
     * Impor Excel menahan memori cukup besar (PhpSpreadsheet tidak melepas
     * workbook di `AssetImportProcessor::readWorkbook()`), jadi seeder sengaja
     * tidak dijalankan ulang per test.
     */
    public function test_it_records_the_sample_for_tenant_sy_through_the_official_paths_and_is_idempotent(): void
    {
        $this->seedAll();

        $this->assertCountsMatchTheSampleData();
        $this->assertEveryAssetHasAnOfficialNumberAndCompleteRelations();
        $this->assertNonBaikStatusesWentThroughTheStatusHistory();
        $this->assertNoActiveTenantIsLeftBehind();

        $before = $this->snapshotCounts();

        // Jalan kedua: tidak boleh menggandakan apa pun.
        $this->seed(DummyAssetSeeder::class);

        $this->assertSame($before, $this->snapshotCounts());
    }

    private function assertCountsMatchTheSampleData(): void
    {
        $sy = $this->syId();
        $expectedAssets = array_sum(array_column($this->rows, 'copies'));
        $expectedRooms = count(array_unique(array_map(fn (array $row): string => mb_strtolower($row['main_location'].'|'.$row['room']), $this->rows)));
        $expectedItems = count(array_unique(array_map(fn (array $row): string => mb_strtolower($row['subcategory'].'|'.$row['item']), $this->rows)));

        $this->assertSame($expectedAssets, $this->assets()->count());
        $this->assertSame($expectedAssets, $this->assets()->where('tenant_id', $sy)->count());
        $this->assertSame($expectedItems, MasterItem::query()->withoutGlobalScopes()->where('tenant_id', $sy)->count());
        $this->assertSame(
            $expectedRooms + 1, // + Ruangan placeholder "Tidak Diketahui" dari LocationSeeder
            Location::query()->withoutGlobalScopes()->where('tenant_id', $sy)->where('level', Location::LEVEL_RUANGAN)->count(),
        );

        foreach (array_unique(array_column($this->rows, 'division')) as $name) {
            $this->assertTrue(
                Division::query()->withoutGlobalScopes()->where('tenant_id', $sy)->where('name', $name)->exists(),
                "Divisi {$name} belum dibuat.",
            );
        }

        // Tenant lain tidak tersentuh oleh seeder.
        foreach (Tenant::query()->where('code', '!=', 'SY')->pluck('id') as $otherId) {
            $this->assertSame(0, $this->assets()->where('tenant_id', $otherId)->count());
            $this->assertSame(0, MasterItem::query()->withoutGlobalScopes()->where('tenant_id', $otherId)->count());
        }
    }

    private function assertEveryAssetHasAnOfficialNumberAndCompleteRelations(): void
    {
        $assets = $this->assets()->get();

        foreach ($assets as $asset) {
            $this->assertMatchesRegularExpression('/^SY-\d{3}-\d{6}-\d{4}$/', $asset->asset_number);
            $this->assertNotNull($asset->master_item_id);
            $this->assertNotNull($asset->location_id);
            $this->assertNotNull($asset->division_id);
            $this->assertNotNull($asset->master_status_id);
            $this->assertStringStartsWith(DummyAssetSeeder::SERIAL_PREFIX, (string) $asset->serial_number);
        }

        $this->assertSame($assets->count(), $assets->pluck('asset_number')->unique()->count());
        $this->assertSame($assets->count(), $assets->pluck('serial_number')->unique()->count());

        $batch = ImportBatch::query()->withoutGlobalScopes()->where('session_id', DummyAssetSeeder::IMPORT_SESSION)->sole();
        $this->assertSame($assets->count(), $batch->rows_ok);
        $this->assertSame(0, $batch->rows_failed);
    }

    private function assertNonBaikStatusesWentThroughTheStatusHistory(): void
    {
        $expected = 0;

        foreach ($this->rows as $row) {
            if ($row['status'] !== 'Baik') {
                $expected += $row['copies'];
            }
        }

        $this->assertGreaterThan(0, $expected);
        $this->assertSame($expected, AssetStatusHistory::query()->withoutGlobalScopes()->count());
        $this->assertSame(
            $expected,
            $this->assets()->whereHas('status', fn ($query) => $query->where('code', '!=', 'BAIK'))->count(),
        );
    }

    private function assertNoActiveTenantIsLeftBehind(): void
    {
        $this->assertFalse(app(TenantContext::class)->has());
    }

    /**
     * @return list<int>
     */
    private function snapshotCounts(): array
    {
        return [
            $this->assets()->count(),
            ImportBatch::query()->withoutGlobalScopes()->count(),
            Location::query()->withoutGlobalScopes()->count(),
            MasterItem::query()->withoutGlobalScopes()->count(),
            Division::query()->withoutGlobalScopes()->count(),
            AssetStatusHistory::query()->withoutGlobalScopes()->count(),
        ];
    }

    public function test_it_refuses_to_run_outside_local_and_testing(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DevUserSeeder::class);
        $this->app->detectEnvironment(fn (): string => 'production');

        try {
            app(DummyAssetSeeder::class)->run();
            $this->fail('Seeder seharusnya menolak jalan di production.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('lingkungan lokal', $exception->getMessage());
        }

        $this->assertSame(0, $this->assets()->count());
    }

    public function test_it_asks_for_the_dev_admin_first(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('DevUserSeeder');

        app(DummyAssetSeeder::class)->run();
    }
}
