<?php

namespace Tests\Feature\Maintenance;

use App\Exceptions\MasterDataDeletionException;
use App\Models\Asset;
use App\Models\AssetMaintenance;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkType;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 6.3a (R22, R23, K1) -- catatan pemeliharaan adalah pemakai pertama Jenis Pekerjaan:
 * angka layar SCR-L16 dihitung dari catatan tenant aktif, catatan menahan buang (BR-08, BR-09),
 * dan jumlah query halaman tidak naik saat jumlah baris naik.
 */
class MaintenanceRecordUsageTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    private Tenant $sy;

    private Tenant $jp;

    private User $admin;

    /** @var array<string, Asset> */
    private array $assets = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->sy = Tenant::factory()->create(['code' => 'SY']);
        $this->jp = Tenant::factory()->create(['code' => 'JP']);
        $this->admin = $this->userWithRole($this->sy, $this->roleWith('admin', ['master.other.manage']));
        app(TenantContext::class)->set($this->sy);
    }

    private function recordsFor(WorkType $workType, int $count): void
    {
        // Satu aset per tenant dipakai ulang: pabrik Ruangan hanya punya 10 kode unik per proses uji.
        $asset = $this->assets[$workType->tenant_id] ??= Asset::factory()->create(['tenant_id' => $workType->tenant_id]);

        AssetMaintenance::factory()->count($count)->create([
            'asset_id' => $asset->id,
            'master_work_type_id' => $workType->id,
        ]);
    }

    /**
     * @return array<string, int>
     */
    private function usageByName(): array
    {
        $usage = [];
        $this->actingAs($this->admin)->withSession([TenantContext::SESSION_KEY => $this->sy->id])
            ->get(route('master-data.work-types.index'))->assertOk()
            ->assertInertia(function (Assert $page) use (&$usage): void {
                foreach ($page->toArray()['props']['work_types'] as $row) {
                    $usage[$row['name']] = $row['usage'];
                }
            });

        return $usage;
    }

    // R22
    public function test_records_count_as_usage_in_the_active_tenant_and_block_discarding(): void
    {
        $used = WorkType::factory()->create(['tenant_id' => $this->sy->id, 'name' => 'Dipakai']);
        $free = WorkType::factory()->create(['tenant_id' => $this->sy->id, 'name' => 'Bebas']);
        $foreign = WorkType::factory()->create(['tenant_id' => $this->jp->id, 'name' => 'Milik JP']);
        $this->recordsFor($used, 2);
        $this->recordsFor($foreign, 1);

        $this->assertSame(['Bebas' => 0, 'Dipakai' => 2], $this->usageByName());
        $this->assertTrue($used->isInUse());
        $this->assertFalse($free->isInUse());

        try {
            $used->discard();
            $this->fail('Jenis Pekerjaan yang punya catatan tidak boleh dibuang.');
        } catch (MasterDataDeletionException) {
            $this->assertNull($used->fresh()->deleted_at);
        }

        $free->discard();
        $this->assertNotNull(WorkType::withTrashed()->findOrFail($free->id)->deleted_at);

        // Menonaktifkan tetap boleh.
        $used->deactivate();
        $this->assertFalse($used->fresh()->is_active);
    }

    // R23
    public function test_the_index_query_count_does_not_grow_with_more_rows(): void
    {
        $first = WorkType::factory()->create(['tenant_id' => $this->sy->id, 'name' => 'Jenis 0']);
        WorkType::factory()->create(['tenant_id' => $this->sy->id, 'name' => 'Jenis 00']);
        $this->recordsFor($first, 1);

        $this->usageByName();
        $few = $this->queryCount();

        foreach (range(1, 8) as $n) {
            $this->recordsFor(WorkType::factory()->create(['tenant_id' => $this->sy->id, 'name' => 'Jenis '.$n]), 1);
        }
        $this->recordsFor($first, 4);

        $many = $this->queryCount();

        $this->assertSame($few, $many);
    }

    private function queryCount(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->usageByName();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }
}
