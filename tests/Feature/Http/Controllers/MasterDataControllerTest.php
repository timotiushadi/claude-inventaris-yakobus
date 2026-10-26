<?php

namespace Tests\Feature\Http\Controllers;

use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 3.1 -- halaman pintu masuk Master Data. Isinya turunan dari
 * layar master yang sudah dibangun dan boleh dilihat; tanpa wewenang satu
 * simpul pun berakhir 403, berwenang tapi belum ada layar berakhir 404.
 */
class MasterDataControllerTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    public function test_a_user_without_any_master_capability_is_forbidden(): void
    {
        $tenant = Tenant::factory()->create();
        $user = $this->userWithRole($tenant, $this->roleWith('sekretariat', ['dashboard.view']));

        $this->actingAs($user)
            ->withSession([TenantContext::SESSION_KEY => $tenant->id])
            ->get(route('master-data.index'))
            ->assertForbidden();
    }

    public function test_a_view_only_borrower_user_sees_just_the_borrower_screen(): void
    {
        $tenant = Tenant::factory()->create();
        // Peminjam dibangun di 3.4; Inventaris hanya memegang kapabilitas lihatnya.
        $user = $this->userWithRole($tenant, $this->roleWith('inventaris', ['master.borrower.view']));

        $this->actingAs($user)
            ->withSession([TenantContext::SESSION_KEY => $tenant->id])
            ->get(route('master-data.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('entries', [
                    ['key' => 'borrowers', 'href' => '/master-data/borrowers', 'scope' => 'tenant'],
                ])
            );
    }

    public function test_the_page_lists_only_built_and_permitted_masters_with_their_scope(): void
    {
        $tenant = Tenant::factory()->create();
        // Tidak memegang master.status.view -- Status Aset harus tidak tampil.
        $user = $this->userWithRole($tenant, $this->roleWith('admin', ['master.other.manage', 'master.borrower.view']));

        $this->actingAs($user)
            ->withSession([TenantContext::SESSION_KEY => $tenant->id])
            ->get(route('master-data.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('master-data/index')
                ->where('entries', [
                    ['key' => 'units', 'href' => '/master-data/units', 'scope' => 'shared'],
                    ['key' => 'transfer_reasons', 'href' => '/master-data/transfer-reasons', 'scope' => 'tenant'],
                    ['key' => 'borrowers', 'href' => '/master-data/borrowers', 'scope' => 'tenant'],
                    ['key' => 'consumable_keywords', 'href' => '/master-data/consumable-keywords', 'scope' => null],
                    ['key' => 'divisions', 'href' => '/master-data/divisions', 'scope' => 'tenant'],
                    ['key' => 'main_locations', 'href' => '/master-data/main-locations', 'scope' => 'tenant'],
                    ['key' => 'work_types', 'href' => '/master-data/work-types', 'scope' => 'tenant'],
                ])
            );
    }

    public function test_the_page_requires_an_active_tenant(): void
    {
        $tenant = Tenant::factory()->create();
        $user = $this->userWithRole($tenant, $this->roleWith('admin', ['master.other.manage']));

        $this->actingAs($user)
            ->get(route('master-data.index'))
            ->assertRedirect(route('tenant.selection'));
    }
}
