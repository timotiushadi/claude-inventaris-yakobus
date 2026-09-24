<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    /**
     * Dashboard dijaga middleware `tenant` (checkpoint 2.6) — visit di sini
     * mensimulasikan pengguna yang sudah memilih tenant di SCR-A02.
     */
    public function test_authenticated_users_with_an_active_tenant_can_visit_the_dashboard()
    {
        // Kode fixture sungguhan (checkpoint 2.10/2.11) -- kode acak factory
        // tidak punya berkas `database/fixtures/dashboard/`, dan sejak
        // DashboardController menyusun blok sungguhan itu bikin 500, bukan 200.
        $tenant = Tenant::factory()->create(['code' => 'SY']);
        $role = Role::factory()->create();
        $user = User::factory()->create();

        UserTenantRole::factory()->create([
            'user_id' => $user->id,
            'tenant_id' => $tenant->id,
            'role_id' => $role->id,
            'granted_by' => $user->id,
        ]);

        $response = $this->actingAs($user)
            ->withSession([TenantContext::SESSION_KEY => $tenant->id])
            ->get(route('dashboard'));

        $response->assertOk();
    }

    /**
     * Tanpa tenant aktif, dashboard mengalihkan ke SCR-A02 — bukan 200 maupun
     * 409. Cakupan penuh perilaku SCR-A02 ada di TenantSelectionTest.
     */
    public function test_authenticated_users_without_an_active_tenant_are_sent_to_tenant_selection()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertRedirect(route('tenant.selection', absolute: false));
    }

    /**
     * Checkpoint 2.9 -- `shell.menu` (MenuBuilder) dikirim begitu tenant
     * aktif ada, dan berisi simpul yang kapabilitasnya dipegang role ini.
     */
    public function test_shell_menu_prop_lists_dashboard_when_the_role_holds_the_view_capability()
    {
        $tenant = Tenant::factory()->create(['code' => 'SY']);
        $user = $this->userWithRole($tenant, $this->roleWith('inventaris', ['dashboard.view']));

        $response = $this->actingAs($user)
            ->withSession([TenantContext::SESSION_KEY => $tenant->id])
            ->get(route('dashboard'));

        $response->assertInertia(fn (Assert $page) => $page
            ->where('shell.menu.0.key', 'dashboard')
        );
    }
}
