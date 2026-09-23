<?php

namespace Tests\Feature\Auth;

use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 2.6 — SCR-A02. Tanpa auto-select, termasuk bagi pengguna dengan
 * satu tenant (UI Blueprint v2.0 G-1/U-04); hanya tenant dengan baris
 * eksplisit `user_tenant_roles` yang tampil (BR-167).
 */
class TenantSelectionTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    public function test_users_with_multiple_tenants_see_every_granted_tenant_and_no_more(): void
    {
        $sy = Tenant::factory()->create(['code' => 'SY']);
        $jp = Tenant::factory()->create(['code' => 'JP']);
        $ag = Tenant::factory()->create(['code' => 'AG']);

        $role = $this->roleWith('admin', []);
        $user = $this->userWithRole($sy, $role);
        $this->userWithRole($jp, $role, $user);
        // $ag sengaja tidak diberi role — tidak boleh ikut tampil.

        $response = $this->actingAs($user)->get(route('tenant.selection'));

        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('auth/tenant-select')
            ->has('tenants', 2)
            ->where('tenants.0.code', 'JP')
            ->where('tenants.1.code', 'SY')
        );

        $response->assertDontSee($ag->code);
    }

    public function test_users_with_one_tenant_still_see_the_selection_screen(): void
    {
        $tenant = Tenant::factory()->create();
        $user = $this->userWithRole($tenant, $this->roleWith('admin', []));

        $response = $this->actingAs($user)->get(route('tenant.selection'));

        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('auth/tenant-select')
            ->has('tenants', 1)
        );
    }

    public function test_selecting_a_granted_tenant_sets_the_context_and_redirects_to_dashboard(): void
    {
        $tenant = Tenant::factory()->create();
        $user = $this->userWithRole($tenant, $this->roleWith('admin', []));

        $response = $this->actingAs($user)->post(route('tenant.selection.store'), [
            'tenant_id' => $tenant->id,
        ]);

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertSame($tenant->id, session(TenantContext::SESSION_KEY));
    }

    public function test_selecting_a_tenant_the_user_has_no_role_in_is_rejected(): void
    {
        $granted = Tenant::factory()->create();
        $foreign = Tenant::factory()->create();
        $user = $this->userWithRole($granted, $this->roleWith('admin', []));

        $response = $this->actingAs($user)->post(route('tenant.selection.store'), [
            'tenant_id' => $foreign->id,
        ]);

        $response->assertForbidden();
        $this->assertNull(session(TenantContext::SESSION_KEY));
    }

    public function test_users_without_any_tenant_role_see_the_critical_empty_state(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('tenant.selection'));

        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('auth/tenant-select')
            ->has('tenants', 0)
        );
        $response->assertOk();
    }

    public function test_visiting_dashboard_without_an_active_tenant_redirects_to_selection(): void
    {
        $tenant = Tenant::factory()->create();
        $user = $this->userWithRole($tenant, $this->roleWith('admin', []));

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertRedirect(route('tenant.selection', absolute: false));
    }
}
