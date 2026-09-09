<?php

namespace Tests\Feature\Authorization;

use App\Models\Tenant;
use App\Models\UserTenantRole;
use App\Support\Authorization\AbilityResolver;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * AbilityResolver adalah titik komputasi kapabilitas satu-satunya (ADR-0003).
 * Yang diuji di sini adalah bentuk jawabannya: benar mengikuti tenant aktif,
 * kosong di keadaan yang memang tidak berwenang, dan memo satu request dapat
 * dibuang.
 *
 * Bukti bahwa perhitungan diulang tiap request ada di AbilityPerRequestTest —
 * test isolasi database-schema.md §8 no. 5.
 */
class AbilityResolverTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    public function test_it_lists_the_abilities_carried_by_the_role_in_the_active_tenant(): void
    {
        $tenant = Tenant::factory()->create();
        $role = $this->roleWith('inventaris', ['asset.manage', 'asset.move']);
        $user = $this->userWithRole($tenant, $role);

        app(TenantContext::class)->set($tenant, remember: false);

        $this->assertSame(['asset.manage', 'asset.move'], app(AbilityResolver::class)->abilities($user));
        $this->assertTrue(app(AbilityResolver::class)->has($user, 'asset.manage'));
        $this->assertFalse(app(AbilityResolver::class)->has($user, 'audit.execute'));
    }

    public function test_abilities_follow_the_active_tenant_and_do_not_leak_between_them(): void
    {
        [$first, $second] = Tenant::factory()->count(2)->create()->all();
        $inventaris = $this->roleWith('inventaris', ['asset.manage']);
        $auditor = $this->roleWith('auditor', ['audit.execute']);

        $user = $this->userWithRole($first, $inventaris);
        UserTenantRole::factory()->create([
            'user_id' => $user->id,
            'tenant_id' => $second->id,
            'role_id' => $auditor->id,
            'granted_by' => $user->id,
        ]);

        $context = app(TenantContext::class);
        $resolver = app(AbilityResolver::class);

        $context->set($first, remember: false);
        $this->assertSame(['asset.manage'], $resolver->abilities($user));

        $context->set($second, remember: false);
        $this->assertSame(['audit.execute'], $resolver->abilities($user));
    }

    public function test_there_are_no_abilities_without_an_active_tenant(): void
    {
        $tenant = Tenant::factory()->create();
        $user = $this->userWithRole($tenant, $this->roleWith('inventaris', ['asset.manage']));

        $this->assertSame([], app(AbilityResolver::class)->abilities($user));
        $this->assertNull(app(AbilityResolver::class)->role($user));
    }

    public function test_a_deactivated_account_holds_no_ability_at_all(): void
    {
        $tenant = Tenant::factory()->create();
        $user = $this->userWithRole($tenant, $this->roleWith('inventaris', ['asset.manage']));
        $user->update(['is_active' => false]);

        app(TenantContext::class)->set($tenant, remember: false);

        $this->assertSame([], app(AbilityResolver::class)->abilities($user));
    }

    public function test_a_user_without_a_row_in_the_active_tenant_holds_nothing(): void
    {
        [$granted, $foreign] = Tenant::factory()->count(2)->create()->all();
        $user = $this->userWithRole($granted, $this->roleWith('inventaris', ['asset.manage']));

        app(TenantContext::class)->set($foreign, remember: false);

        $this->assertSame([], app(AbilityResolver::class)->abilities($user));
    }

    public function test_the_role_of_the_active_tenant_is_reported(): void
    {
        $tenant = Tenant::factory()->create();
        $role = $this->roleWith('bendahara', ['report.export']);
        $user = $this->userWithRole($tenant, $role);

        app(TenantContext::class)->set($tenant, remember: false);

        $this->assertSame($role->id, app(AbilityResolver::class)->role($user)?->id);
    }

    public function test_the_memo_holds_within_one_request_and_flush_drops_it(): void
    {
        $tenant = Tenant::factory()->create();
        $role = $this->roleWith('inventaris', ['asset.manage']);
        $user = $this->userWithRole($tenant, $role);

        app(TenantContext::class)->set($tenant, remember: false);
        $resolver = app(AbilityResolver::class);

        $this->assertSame(['asset.manage'], $resolver->abilities($user));

        // Perubahan langsung ke tabel, tanpa lewat TenantRoleAssignment yang
        // memanggil flush() sendiri — supaya memo-nya benar-benar teruji.
        DB::table('role_permissions')->where('role_id', $role->id)->delete();

        $this->assertSame(['asset.manage'], $resolver->abilities($user), 'Memo satu request seharusnya masih memegang hasil lama.');

        $resolver->flush();

        $this->assertSame([], $resolver->abilities($user));
    }
}
