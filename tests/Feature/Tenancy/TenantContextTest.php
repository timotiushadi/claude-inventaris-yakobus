<?php

namespace Tests\Feature\Tenancy;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Support\Tenancy\TenantAccess;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Perilaku tenant aktif di sisi server: dipulihkan dari session, divalidasi ulang
 * setiap request, dan gugur begitu haknya hilang.
 *
 * Validasi ulang tiap request adalah syarat ADR-0003 — pencabutan role berlaku
 * seketika, tidak menunggu login ulang. Satu sesi memegang satu tenant aktif
 * (BR-167), dan berpindah tenant selalu aksi sadar (PRD-10 tahap 5).
 *
 * Checkpoint ini tidak menghasilkan layar apa pun; SCR-A02 Pemilihan Tenant milik
 * checkpoint 2.6. Route di test ini hanya alat ukur, bukan route aplikasi.
 */
class TenantContextTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->get('/__tenant-probe', fn () => response()->json([
            'tenant_id' => app(TenantContext::class)->idOrNull(),
        ]));

        Route::middleware(['web', 'tenant'])->get('/__tenant-required', fn () => response()->json([
            'tenant_id' => app(TenantContext::class)->id(),
        ]));
    }

    public function test_a_guest_has_no_active_tenant(): void
    {
        $this->get('/__tenant-probe')->assertOk()->assertJson(['tenant_id' => null]);
    }

    public function test_a_single_granted_tenant_is_selected_automatically(): void
    {
        $tenant = Tenant::factory()->create();
        $user = $this->userWithAccess([$tenant]);

        $this->actingAs($user)
            ->get('/__tenant-probe')
            ->assertOk()
            ->assertJson(['tenant_id' => $tenant->id])
            ->assertSessionHas(TenantContext::SESSION_KEY, $tenant->id);
    }

    public function test_several_granted_tenants_leave_the_choice_open(): void
    {
        $tenants = Tenant::factory()->count(3)->create();
        $user = $this->userWithAccess($tenants->all());

        $this->actingAs($user)
            ->get('/__tenant-probe')
            ->assertOk()
            ->assertJson(['tenant_id' => null])
            ->assertSessionMissing(TenantContext::SESSION_KEY);
    }

    public function test_a_remembered_tenant_is_restored_from_the_session(): void
    {
        $tenants = Tenant::factory()->count(3)->create();
        $chosen = $tenants[1];
        $user = $this->userWithAccess($tenants->all());

        $this->actingAs($user)
            ->withSession([TenantContext::SESSION_KEY => $chosen->id])
            ->get('/__tenant-probe')
            ->assertOk()
            ->assertJson(['tenant_id' => $chosen->id]);
    }

    public function test_a_revoked_tenant_is_dropped_on_the_next_request(): void
    {
        $tenants = Tenant::factory()->count(3)->create();
        $revoked = $tenants[0];
        $user = $this->userWithAccess($tenants->all());

        UserTenantRole::query()
            ->where('user_id', $user->id)
            ->where('tenant_id', $revoked->id)
            ->delete();

        $this->actingAs($user)
            ->withSession([TenantContext::SESSION_KEY => $revoked->id])
            ->get('/__tenant-probe')
            ->assertOk()
            ->assertJson(['tenant_id' => null])
            ->assertSessionMissing(TenantContext::SESSION_KEY);
    }

    public function test_revoking_one_tenant_leaves_the_others_untouched(): void
    {
        [$kept, $revoked] = Tenant::factory()->count(2)->create()->all();
        $user = $this->userWithAccess([$kept, $revoked]);

        UserTenantRole::query()
            ->where('user_id', $user->id)
            ->where('tenant_id', $revoked->id)
            ->delete();

        // Satu tenant tersisa, jadi pemilihan otomatis berlaku lagi.
        $this->actingAs($user)
            ->withSession([TenantContext::SESSION_KEY => $revoked->id])
            ->get('/__tenant-probe')
            ->assertOk()
            ->assertJson(['tenant_id' => $kept->id]);
    }

    public function test_a_deactivated_tenant_cannot_become_active(): void
    {
        $tenant = Tenant::factory()->inactive()->create();
        $user = $this->userWithAccess([$tenant]);

        $this->actingAs($user)
            ->withSession([TenantContext::SESSION_KEY => $tenant->id])
            ->get('/__tenant-probe')
            ->assertOk()
            ->assertJson(['tenant_id' => null]);
    }

    /**
     * Akun nonaktif tidak memegang satu tenant pun (PRD-10 FR-21 §Pencabutan).
     *
     * Diuji langsung pada TenantAccess, bukan lewat route: sejak checkpoint 2.5
     * middleware EnsureAccountIsActive memutus sesi akun nonaktif sebelum
     * ResolveTenantContext sempat berjalan, sehingga route tidak lagi dapat
     * membuktikan apa pun tentang lapis ini.
     */
    public function test_a_deactivated_account_loses_every_tenant_at_once(): void
    {
        $tenants = Tenant::factory()->count(2)->create();
        $user = $this->userWithAccess($tenants->all());
        $user->update(['is_active' => false]);

        $granted = app(TenantAccess::class)->grantedTenants($user);

        $this->assertTrue($granted->isEmpty());
        $this->assertFalse(app(TenantAccess::class)->hasAccess($user, $tenants[0]->id));
    }

    /**
     * Dan sesinya sendiri diputus sebelum konteks tenant dihitung — lapis di
     * atas yang lahir bersama checkpoint 2.5.
     */
    public function test_a_deactivated_account_never_reaches_a_tenant_scoped_route(): void
    {
        $tenants = Tenant::factory()->count(2)->create();
        $user = $this->userWithAccess($tenants->all());
        $user->update(['is_active' => false]);

        $this->actingAs($user)
            ->withSession([TenantContext::SESSION_KEY => $tenants[0]->id])
            ->get('/__tenant-probe')
            ->assertRedirect(route('login'))
            ->assertSessionMissing(TenantContext::SESSION_KEY);
    }

    public function test_a_route_that_needs_a_tenant_is_closed_without_one(): void
    {
        $tenants = Tenant::factory()->count(2)->create();
        $user = $this->userWithAccess($tenants->all());

        $this->actingAs($user)->get('/__tenant-required')->assertStatus(409);
    }

    public function test_a_route_that_needs_a_tenant_opens_once_one_is_active(): void
    {
        $tenant = Tenant::factory()->create();
        $user = $this->userWithAccess([$tenant]);

        $this->actingAs($user)
            ->get('/__tenant-required')
            ->assertOk()
            ->assertJson(['tenant_id' => $tenant->id]);
    }

    /**
     * Pengguna dengan satu baris role eksplisit per tenant (BR-167).
     *
     * @param  array<int, Tenant>  $tenants
     */
    protected function userWithAccess(array $tenants): User
    {
        $user = User::factory()->create();
        $role = Role::factory()->create(['code' => 'inventaris']);

        foreach ($tenants as $tenant) {
            UserTenantRole::factory()->create([
                'user_id' => $user->id,
                'tenant_id' => $tenant->id,
                'role_id' => $role->id,
                'granted_by' => $user->id,
            ]);
        }

        return $user;
    }
}
