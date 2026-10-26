<?php

namespace Tests\Feature\Maintenance;

use App\Exceptions\AppendOnlyRecordException;
use App\Exceptions\MaintenanceRecordException;
use App\Models\Asset;
use App\Models\AssetMaintenance;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkType;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Checkpoint 6.3a (R18, R19) -- tabel `asset_maintenances` hanya-tambah (BR-20, S-04): ubah dan
 * hapus ditolak di model dan builder, rute hanya catat dan foto, dan tenant catatan harus sama
 * dengan tenant asetnya (ADR-0001).
 */
class AssetMaintenanceModelTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Tenant $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
        $this->other = Tenant::factory()->create(['code' => 'JP']);
        app(TenantContext::class)->set($this->tenant);
    }

    private function record(): AssetMaintenance
    {
        $asset = Asset::factory()->create(['tenant_id' => $this->tenant->id]);

        return AssetMaintenance::factory()->create(['asset_id' => $asset->id]);
    }

    // R18
    public function test_updates_and_deletes_are_refused_on_the_model_and_in_bulk(): void
    {
        $record = $this->record();
        $asset = $record->asset;

        $attempts = [
            'update model' => fn () => $record->update(['condition_note' => 'diubah']),
            'delete model' => fn () => $record->delete(),
            'force delete model' => fn () => $record->forceDelete(),
            'update massal' => fn () => AssetMaintenance::query()->update(['condition_note' => 'x']),
            'update lewat relasi' => fn () => $asset->maintenances()->update(['condition_note' => 'x']),
            'delete massal' => fn () => AssetMaintenance::query()->delete(),
            'delete lewat relasi' => fn () => $asset->maintenances()->delete(),
            'touch massal' => fn () => AssetMaintenance::query()->touch(),
        ];

        foreach ($attempts as $label => $attempt) {
            try {
                $attempt();
                $this->fail("{$label} seharusnya ditolak.");
            } catch (AppendOnlyRecordException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertNull($record->fresh()->condition_note);
        $this->assertSame(1, AssetMaintenance::query()->count());
    }

    public function test_only_the_record_and_photo_routes_exist_for_maintenances(): void
    {
        $found = [];

        foreach (Route::getRoutes() as $route) {
            if (str_contains($route->uri(), 'maintenances')) {
                $found[] = implode('|', array_diff($route->methods(), ['HEAD'])).' '.$route->getName();
            }
        }

        sort($found);
        $this->assertSame(['GET assets.maintenances.photo', 'POST assets.maintenances.store'], $found);
    }

    // R19
    public function test_a_record_cannot_be_created_for_an_asset_of_another_tenant(): void
    {
        $theirAsset = Asset::factory()->create(['tenant_id' => $this->other->id]);
        $workType = WorkType::factory()->create(['tenant_id' => $this->tenant->id]);

        $this->expectException(MaintenanceRecordException::class);

        AssetMaintenance::create([
            'asset_id' => $theirAsset->id,
            'master_work_type_id' => $workType->id,
            'maintenance_date' => '2026-10-20',
            'created_by' => User::factory()->create()->id,
        ]);
    }

    public function test_the_factory_builds_a_record_in_the_tenant_of_its_asset(): void
    {
        $record = $this->record()->fresh();

        $this->assertSame($this->tenant->id, $record->tenant_id);
        $this->assertSame($this->tenant->id, $record->workType->tenant_id);
        $this->assertSame('2026-10-20', $record->maintenance_date->toDateString());
        $this->assertNull($record->cost);
    }
}
