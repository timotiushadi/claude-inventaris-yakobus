<?php

namespace Tests\Feature\Transfers;

use App\Enums\AcquisitionSource;
use App\Models\Asset;
use App\Models\Tenant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * Migrasi `assets.acquisition_source` dari ENUM ke string(30) (checkpoint 5.6b, G-81): nilai lama utuh,
 * nilai `hibah_antar_tenant` diterima, dan `down()` MENOLAK bila masih ada aset hibah (data tidak hilang
 * diam-diam). `migrate:fresh` di SQLite sudah dibuktikan oleh seluruh test yang memakai RefreshDatabase;
 * percobaan up/down/up di MySQL ada di grup `mysql` (`GrantReceiverConcurrencyTest`).
 */
class AcquisitionSourceMigrationTest extends TestCase
{
    use RefreshDatabase;

    private function migration(): Migration
    {
        return require database_path('migrations/2026_10_13_010001_change_acquisition_source_to_string_on_assets_table.php');
    }

    private function asset(AcquisitionSource $source): Asset
    {
        $tenant = Tenant::factory()->create();

        return Asset::factory()->create(['tenant_id' => $tenant->id, 'acquisition_source' => $source]);
    }

    public function test_the_column_is_a_string_that_accepts_the_three_sources_and_keeps_old_values(): void
    {
        $purchase = $this->asset(AcquisitionSource::Pembelian);
        $donation = $this->asset(AcquisitionSource::Donasi);
        $grant = $this->asset(AcquisitionSource::HibahAntarTenant);

        $this->assertSame(AcquisitionSource::Pembelian, $purchase->fresh()->acquisition_source);
        $this->assertSame(AcquisitionSource::Donasi, $donation->fresh()->acquisition_source);
        $this->assertSame(AcquisitionSource::HibahAntarTenant, $grant->fresh()->acquisition_source);
        $this->assertSame('hibah_antar_tenant', DB::table('assets')->where('id', $grant->id)->value('acquisition_source'));
    }

    public function test_the_column_stays_not_null_without_a_default(): void
    {
        $column = collect(Schema::getColumns('assets'))->firstWhere('name', 'acquisition_source');

        $this->assertFalse($column['nullable']);
        $this->assertNull($column['default']);
    }

    public function test_down_refuses_while_a_grant_asset_exists_and_leaves_the_data_alone(): void
    {
        $this->asset(AcquisitionSource::Pembelian);
        $grant = $this->asset(AcquisitionSource::HibahAntarTenant);

        try {
            $this->migration()->down();
            $this->fail('down() seharusnya menolak.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('hibah_antar_tenant', $e->getMessage());
        }

        $this->assertSame('hibah_antar_tenant', DB::table('assets')->where('id', $grant->id)->value('acquisition_source'));
        $this->assertSame(2, DB::table('assets')->count());
    }

    public function test_down_then_up_round_trips_when_no_grant_asset_exists(): void
    {
        $purchase = $this->asset(AcquisitionSource::Pembelian);
        $donation = $this->asset(AcquisitionSource::Donasi);

        $this->migration()->down();

        // ENUM lama kembali: nilai hibah ditolak basis data.
        try {
            $this->asset(AcquisitionSource::HibahAntarTenant);
            $this->fail('ENUM lama seharusnya menolak hibah_antar_tenant.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        $this->assertSame('pembelian', DB::table('assets')->where('id', $purchase->id)->value('acquisition_source'));
        $this->assertSame('donasi', DB::table('assets')->where('id', $donation->id)->value('acquisition_source'));

        $this->migration()->up();

        $this->assertSame(AcquisitionSource::HibahAntarTenant, $this->asset(AcquisitionSource::HibahAntarTenant)->fresh()->acquisition_source);
        $this->assertSame('pembelian', DB::table('assets')->where('id', $purchase->id)->value('acquisition_source'));
    }

    public function test_the_enum_lists_match_the_rules(): void
    {
        $this->assertSame(['pembelian', 'donasi'], AcquisitionSource::manual());
        $this->assertSame(['pembelian', 'donasi', 'hibah_antar_tenant'], AcquisitionSource::values());
    }
}
