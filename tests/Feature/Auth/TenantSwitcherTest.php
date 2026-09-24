<?php

namespace Tests\Feature\Auth;

use App\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Checkpoint 2.7 — SCR-A03. Panel/data di sisi client dibangun dari shared
 * prop `auth.active_tenant` + `auth.switchable_tenants` (`HandleInertiaRequests`,
 * lihat catatan §6 checkpoint 2.7); aksi pindah reuse `tenant.selection.store`
 * dari 2.6 apa adanya (BR-167 tetap ditegakkan di sana, tidak diuji ulang di
 * sini). Draft aset (N-02) tidak diuji — modulnya belum ada di titik ini.
 */
class TenantSwitcherTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    public function test_shared_props_stay_empty_before_a_tenant_is_active(): void
    {
        $tenant = Tenant::factory()->create();
        $user = $this->userWithRole($tenant, $this->roleWith('admin', []));

        $response = $this->actingAs($user)->get(route('tenant.selection'));

        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('auth.active_tenant')
            ->missing('auth.switchable_tenants')
        );
    }

    public function test_active_user_with_multiple_tenants_sees_active_tenant_and_full_switchable_list(): void
    {
        $sy = Tenant::factory()->create(['code' => 'SY']);
        $jp = Tenant::factory()->create(['code' => 'JP']);

        $role = $this->roleWith('admin', []);
        $user = $this->userWithRole($sy, $role);
        $this->userWithRole($jp, $role, $user);

        $this->actingAs($user)->post(route('tenant.selection.store'), ['tenant_id' => $sy->id]);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.active_tenant.code', 'SY')
            ->has('auth.switchable_tenants', 2)
        );

        /** @var array<int, array{code: string, is_active: bool}> $switchable */
        $switchable = $response->viewData('page')['props']['auth']['switchable_tenants'];
        $byCode = array_column($switchable, 'is_active', 'code');

        $this->assertTrue($byCode['SY']);
        $this->assertFalse($byCode['JP']);
    }

    public function test_active_user_with_one_tenant_sees_no_other_switchable_tenant(): void
    {
        // Kode fixture sungguhan (checkpoint 2.10/2.11) -- dashboard sekarang
        // benar-benar menyusun blok, bukan placeholder.
        $tenant = Tenant::factory()->create(['code' => 'SY']);
        $user = $this->userWithRole($tenant, $this->roleWith('admin', []));

        $this->actingAs($user)->post(route('tenant.selection.store'), ['tenant_id' => $tenant->id]);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->has('auth.switchable_tenants', 1)
            ->where('auth.switchable_tenants.0.is_active', true)
        );
    }

    public function test_switching_from_an_active_tenant_to_another_granted_tenant_changes_the_context(): void
    {
        $sy = Tenant::factory()->create(['code' => 'SY']);
        $jp = Tenant::factory()->create(['code' => 'JP']);

        $role = $this->roleWith('admin', []);
        $user = $this->userWithRole($sy, $role);
        $this->userWithRole($jp, $role, $user);

        $this->actingAs($user)->post(route('tenant.selection.store'), ['tenant_id' => $sy->id]);

        $response = $this->actingAs($user)->post(route('tenant.selection.store'), ['tenant_id' => $jp->id]);

        $response->assertRedirect(route('dashboard', absolute: false));
        $this->assertSame($jp->id, session(TenantContext::SESSION_KEY));
    }

    public function test_switching_to_a_tenant_the_user_has_no_role_in_is_rejected_and_keeps_the_active_context(): void
    {
        $sy = Tenant::factory()->create(['code' => 'SY']);
        $foreign = Tenant::factory()->create();
        $user = $this->userWithRole($sy, $this->roleWith('admin', []));

        $this->actingAs($user)->post(route('tenant.selection.store'), ['tenant_id' => $sy->id]);

        $response = $this->actingAs($user)->post(route('tenant.selection.store'), ['tenant_id' => $foreign->id]);

        $response->assertForbidden();
        $this->assertSame($sy->id, session(TenantContext::SESSION_KEY));
    }
}
