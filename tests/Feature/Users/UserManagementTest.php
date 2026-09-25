<?php

namespace Tests\Feature\Users;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * SCR-M01-M05 Pengguna & Akses, checkpoint 3.8 (FR-21, PRD-10 § Jangkauan
 * Admin). `$this->admin` memegang role Admin di SY dan JP, TIDAK di AG --
 * seluruh test jangkauan di sini bertumpu pada perbedaan itu.
 */
class UserManagementTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    private Tenant $sy;

    private Tenant $jp;

    private Tenant $ag;

    private Role $adminRole;

    private Role $inventarisRole;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sy = Tenant::factory()->create(['code' => 'SY']);
        $this->jp = Tenant::factory()->create(['code' => 'JP']);
        $this->ag = Tenant::factory()->create(['code' => 'AG']);

        $this->adminRole = $this->roleWith('admin', ['user-role.manage']);
        $this->inventarisRole = $this->roleWith('inventaris', ['asset.view']);

        $this->admin = $this->userWithRole($this->sy, $this->adminRole);
        $this->userWithRole($this->jp, $this->adminRole, $this->admin);
    }

    public function test_non_admin_cannot_open_the_user_list(): void
    {
        $nonAdmin = $this->userWithRole($this->sy, $this->inventarisRole);

        $this->as($nonAdmin)->get(route('users.index'))->assertForbidden();
    }

    public function test_role_summary_is_limited_to_tenants_within_admin_reach(): void
    {
        $target = $this->userWithRole($this->sy, $this->inventarisRole);
        $this->userWithRole($this->ag, $this->inventarisRole, $target);

        $this->as($this->admin)->get(route('users.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('users/index')
                ->where('users.0.role_summary', fn (string $summary) => str_contains($summary, 'SY') && ! str_contains($summary, 'AG'))
            );
    }

    public function test_creating_a_user_forces_a_password_change_and_grants_no_access_yet(): void
    {
        $response = $this->as($this->admin)->post(route('users.store'), [
            'name' => 'Budi Santoso',
            'email' => 'budi@example.test',
            'temporary_password' => 'Sandi-Sementara-1',
            'temporary_password_confirmation' => 'Sandi-Sementara-1',
        ]);

        $created = User::query()->where('email', 'budi@example.test')->firstOrFail();

        $response->assertRedirect(route('users.roles.create', $created));
        $this->assertTrue($created->must_change_password);
        $this->assertTrue($created->is_active);
        $this->assertTrue(Hash::check('Sandi-Sementara-1', $created->password));
        $this->assertSame(0, UserTenantRole::query()->where('user_id', $created->id)->count());
    }

    public function test_granting_a_role_outside_admin_reach_is_rejected(): void
    {
        $target = User::factory()->create();

        $this->as($this->admin)->post(route('users.roles.store', $target), [
            'tenant_id' => $this->ag->id,
            'role_id' => $this->inventarisRole->id,
        ])->assertSessionHasErrors('tenant_id');

        $this->assertSame(0, UserTenantRole::query()->where('user_id', $target->id)->count());
    }

    public function test_granting_a_role_within_reach_records_the_row_and_a_granted_event(): void
    {
        $target = User::factory()->create();

        $this->as($this->admin)->post(route('users.roles.store', $target), [
            'tenant_id' => $this->jp->id,
            'role_id' => $this->inventarisRole->id,
        ])->assertRedirect(route('users.show', $target));

        $this->assertDatabaseHas('user_tenant_roles', [
            'user_id' => $target->id,
            'tenant_id' => $this->jp->id,
            'role_id' => $this->inventarisRole->id,
        ]);

        $this->assertDatabaseHas('user_tenant_role_events', [
            'user_id' => $target->id,
            'tenant_id' => $this->jp->id,
            'event' => 'granted',
            'actor_id' => $this->admin->id,
        ]);
    }

    public function test_granting_a_second_role_in_the_same_tenant_is_rejected(): void
    {
        $target = $this->userWithRole($this->jp, $this->inventarisRole);

        $this->as($this->admin)->post(route('users.roles.store', $target), [
            'tenant_id' => $this->jp->id,
            'role_id' => $this->adminRole->id,
        ])->assertSessionHasErrors('tenant_id');

        $this->assertSame(1, UserTenantRole::query()->where('user_id', $target->id)->where('tenant_id', $this->jp->id)->count());
    }

    public function test_changing_role_keeps_one_row_and_records_a_role_changed_event(): void
    {
        $target = $this->userWithRole($this->jp, $this->inventarisRole);

        $this->as($this->admin)->put(route('users.roles.update', [$target, $this->jp]), [
            'role_id' => $this->adminRole->id,
        ])->assertRedirect(route('users.show', $target));

        $this->assertSame(1, UserTenantRole::query()->where('user_id', $target->id)->where('tenant_id', $this->jp->id)->count());
        $this->assertDatabaseHas('user_tenant_roles', [
            'user_id' => $target->id,
            'tenant_id' => $this->jp->id,
            'role_id' => $this->adminRole->id,
        ]);
        $this->assertDatabaseHas('user_tenant_role_events', [
            'user_id' => $target->id,
            'tenant_id' => $this->jp->id,
            'event' => 'role_changed',
        ]);
    }

    public function test_revoking_a_role_leaves_other_tenants_untouched(): void
    {
        $target = $this->userWithRole($this->sy, $this->inventarisRole);
        $this->userWithRole($this->jp, $this->inventarisRole, $target);

        $this->as($this->admin)->delete(route('users.roles.destroy', [$target, $this->sy]))
            ->assertRedirect(route('users.show', $target));

        $this->assertDatabaseMissing('user_tenant_roles', ['user_id' => $target->id, 'tenant_id' => $this->sy->id]);
        $this->assertDatabaseHas('user_tenant_roles', ['user_id' => $target->id, 'tenant_id' => $this->jp->id]);
    }

    public function test_revoking_a_role_outside_admin_reach_is_forbidden(): void
    {
        $target = $this->userWithRole($this->ag, $this->inventarisRole);

        $this->as($this->admin)->delete(route('users.roles.destroy', [$target, $this->ag]))->assertForbidden();

        $this->assertDatabaseHas('user_tenant_roles', ['user_id' => $target->id, 'tenant_id' => $this->ag->id]);
    }

    public function test_deactivating_is_blocked_when_admin_lacks_reach_over_every_tenant_of_the_target(): void
    {
        $target = $this->userWithRole($this->sy, $this->inventarisRole);
        $this->userWithRole($this->ag, $this->inventarisRole, $target);

        $this->as($this->admin)->put(route('users.deactivate', $target))->assertForbidden();

        $this->assertTrue($target->fresh()->is_active);
    }

    public function test_deactivating_cuts_all_access_without_deleting_the_rows(): void
    {
        $target = $this->userWithRole($this->sy, $this->inventarisRole);
        $this->userWithRole($this->jp, $this->inventarisRole, $target);

        $this->as($this->admin)->put(route('users.deactivate', $target))
            ->assertRedirect(route('users.show', $target));

        $target->refresh();
        $this->assertFalse($target->is_active);
        $this->assertSame(2, UserTenantRole::query()->where('user_id', $target->id)->count());
    }

    public function test_reactivating_restores_access_without_regranting_each_row(): void
    {
        $target = $this->userWithRole($this->sy, $this->inventarisRole);
        $target->update(['is_active' => false]);

        $this->as($this->admin)->put(route('users.reactivate', $target))
            ->assertRedirect(route('users.show', $target));

        $target->refresh();
        $this->assertTrue($target->is_active);
        $this->assertDatabaseHas('user_tenant_roles', ['user_id' => $target->id, 'tenant_id' => $this->sy->id]);
    }

    public function test_admin_editing_another_users_identity_is_logged_with_admin_as_actor(): void
    {
        $target = $this->userWithRole($this->sy, $this->inventarisRole);
        $target->update(['name' => 'Nama Lama', 'email' => 'lama@example.test']);

        $this->as($this->admin)->put(route('users.update', $target), [
            'name' => 'Nama Baru',
            'email' => 'baru@example.test',
        ])->assertRedirect(route('users.show', $target));

        $this->assertDatabaseHas('user_identity_events', [
            'user_id' => $target->id,
            'field' => 'name',
            'old_value' => 'Nama Lama',
            'new_value' => 'Nama Baru',
            'actor_id' => $this->admin->id,
        ]);
        $this->assertDatabaseHas('user_identity_events', [
            'user_id' => $target->id,
            'field' => 'email',
            'old_value' => 'lama@example.test',
            'new_value' => 'baru@example.test',
            'actor_id' => $this->admin->id,
        ]);
    }

    private function as(User $user): self
    {
        return $this->actingAs($user)->withSession([TenantContext::SESSION_KEY => $this->sy->id]);
    }
}
