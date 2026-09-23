<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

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
        $tenant = Tenant::factory()->create();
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
}
