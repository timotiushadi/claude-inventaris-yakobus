<?php

namespace Tests\Feature\MasterData;

use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsTenantRoles;
use Tests\Concerns\BuildsUsageWorld;
use Tests\TestCase;

/**
 * Checkpoint 4.5c -- angka pemakaian di layar master dihitung dengan satu
 * kueri agregat per tabel pemakai, jadi jumlah kueri halaman indeks tidak naik
 * saat jumlah aset naik (baris master tetap sama).
 */
class MasterUsageQueryCountTest extends TestCase
{
    use BuildsTenantRoles, BuildsUsageWorld, RefreshDatabase;

    private Tenant $tenant;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
        $this->admin = $this->userWithRole($this->tenant, $this->roleWith('admin', [
            'master.other.manage', 'master.status.view', 'master.category.view', 'location.view',
        ]));
    }

    public function test_index_pages_do_not_issue_more_queries_when_the_asset_count_grows(): void
    {
        $first = $this->assetOf($this->tenant);
        $this->componentOn($first);
        $this->siblingOf($first);
        $this->siblingOf($first);

        $routes = [
            'master-data.units.index',
            'master-data.statuses.index',
            'master-data.categories.index',
            'master-data.divisions.index',
            'master-data.main-locations.index',
            'master-data.work-types.index',
            'locations.index',
            'locations.rooms.index',
        ];

        // Pemanasan: permintaan pertama ikut memuat peran dan kapabilitas pengguna.
        $this->queryCounts($routes);

        $few = $this->queryCounts($routes);

        foreach (range(1, 27) as $ignored) {
            $this->siblingOf($first);
        }

        $many = $this->queryCounts($routes);

        $this->assertSame($few, $many);
    }

    /**
     * @param  list<string>  $routes
     * @return array<string, int>
     */
    private function queryCounts(array $routes): array
    {
        $counts = [];

        foreach ($routes as $name) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->admin)->withSession([TenantContext::SESSION_KEY => $this->tenant->id])
                ->get(route($name))->assertOk();
            DB::disableQueryLog();

            $counts[$name] = count(DB::getQueryLog());
        }

        return $counts;
    }
}
