<?php

namespace Tests\Feature\Authorization;

use App\Models\Tenant;
use App\Models\User;
use App\Support\Authorization\AbilityResolver;
use App\Support\Authorization\TenantRoleAssignment;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Test isolasi docs/architecture/database-schema.md §8 no. 5 — kapabilitas
 * dihitung ulang tiap request, bukan dibaca dari session.
 *
 * Hanya dua request berurutan yang dapat membuktikannya: session dibuat
 * identik di keduanya, dan yang berubah di antaranya hanya baris di database.
 * Bila hasilnya ikut berubah, perhitungannya memang bukan dari session, dan
 * pencabutan berlaku seketika tanpa menunggu login ulang (ADR-0003).
 *
 * Route di sini alat ukur, bukan route aplikasi — pola yang sama dipakai
 * TenantContextTest di checkpoint 2.3. Layar sungguhan baru lahir di 2.9, dan
 * route placeholder di routes/web.php dilarang (C10).
 */
class AbilityPerRequestTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware('web')->get('/__ability-probe', function () {
            $user = request()->user();

            return response()->json([
                'abilities' => $user instanceof User ? app(AbilityResolver::class)->abilities($user) : [],
                'can_manage_assets' => $user?->can('asset.manage') ?? false,
            ]);
        });

        Route::middleware(['web', 'can:asset.manage'])->get('/__ability-guarded', fn () => response()->json([
            'ok' => true,
        ]));
    }

    public function test_changing_a_role_takes_effect_on_the_very_next_request(): void
    {
        $tenant = Tenant::factory()->create();
        $inventaris = $this->roleWith('inventaris', ['asset.manage']);
        $auditor = $this->roleWith('auditor', ['audit.execute']);
        $actor = User::factory()->create();
        $user = $this->userWithRole($tenant, $inventaris);

        $session = [TenantContext::SESSION_KEY => $tenant->id];

        $this->actingAs($user)
            ->withSession($session)
            ->get('/__ability-probe')
            ->assertOk()
            ->assertJson(['abilities' => ['asset.manage'], 'can_manage_assets' => true]);

        app(TenantRoleAssignment::class)->changeRole($user, $tenant, $auditor, $actor);

        // Session persis sama seperti request pertama. Yang berubah hanya baris
        // di database.
        $this->actingAs($user)
            ->withSession($session)
            ->get('/__ability-probe')
            ->assertOk()
            ->assertJson(['abilities' => ['audit.execute'], 'can_manage_assets' => false]);
    }

    public function test_revoking_access_takes_effect_on_the_very_next_request(): void
    {
        $tenant = Tenant::factory()->create();
        $inventaris = $this->roleWith('inventaris', ['asset.manage']);
        $actor = User::factory()->create();
        $user = $this->userWithRole($tenant, $inventaris);

        $session = [TenantContext::SESSION_KEY => $tenant->id];

        $this->actingAs($user)->withSession($session)->get('/__ability-guarded')->assertOk();

        app(TenantRoleAssignment::class)->revoke($user, $tenant, $actor);

        $this->actingAs($user)->withSession($session)->get('/__ability-guarded')->assertForbidden();
    }

    public function test_the_session_never_carries_roles_or_abilities(): void
    {
        $tenant = Tenant::factory()->create();
        $user = $this->userWithRole($tenant, $this->roleWith('inventaris', ['asset.manage']));

        $this->actingAs($user)->get('/__ability-probe')->assertOk();

        $suspect = array_values(array_filter(
            array_keys(session()->all()),
            fn (string $key): bool => str_contains($key, 'abilit')
                || str_contains($key, 'role')
                || str_contains($key, 'permission'),
        ));

        $this->assertSame([], $suspect, 'Session tidak boleh menyimpan role maupun ability (ADR-0003).');
    }

    public function test_a_guarded_route_is_closed_to_a_role_without_the_ability(): void
    {
        $tenant = Tenant::factory()->create();
        $user = $this->userWithRole($tenant, $this->roleWith('auditor', ['audit.execute']));

        $this->actingAs($user)->get('/__ability-guarded')->assertForbidden();
    }

    public function test_a_guarded_route_is_closed_without_an_active_tenant(): void
    {
        $tenants = Tenant::factory()->count(2)->create();
        $role = $this->roleWith('inventaris', ['asset.manage']);
        $user = $this->userWithRole($tenants[0], $role);
        $this->userWithRole($tenants[1], $role, $user);

        // Dua tenant dan belum ada yang dipilih: tidak ada tenant aktif, jadi
        // tidak ada kapabilitas — kewenangan selalu melekat pada satu tenant.
        $this->actingAs($user)->get('/__ability-guarded')->assertForbidden();
    }

    public function test_a_guest_holds_no_ability(): void
    {
        $this->get('/__ability-probe')->assertOk()->assertJson([
            'abilities' => [],
            'can_manage_assets' => false,
        ]);
    }
}
