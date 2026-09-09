<?php

namespace Tests\Feature\Authorization;

use App\Exceptions\RoleAssignmentException;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use App\Models\UserTenantRoleEvent;
use App\Support\Authorization\TenantRoleAssignment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTenantRoles;
use Tests\TestCase;

/**
 * Test isolasi docs/architecture/database-schema.md §8 no. 3 dan no. 4.
 *
 * No. 3 — mencabut role di satu tenant tidak menyentuh akses ke tenant lain
 * (FR-21 Pencabutan). No. 4 — mencabut lalu memberi lagi meninggalkan dua baris
 * di user_tenant_role_events, bukan satu, supaya riwayat yang dibutuhkan
 * SCR-M04 tidak hilang saat akses dipulihkan (ADR-0003).
 *
 * Keduanya menguji TenantRoleAssignment, bukan menulis baris event sendiri —
 * test yang menulis event-nya sendiri tidak membuktikan apa pun tentang kode.
 */
class TenantRoleAssignmentTest extends TestCase
{
    use BuildsTenantRoles, RefreshDatabase;

    public function test_revoking_one_tenant_leaves_access_to_the_others_intact(): void
    {
        [$revoked, $kept] = Tenant::factory()->count(2)->create()->all();
        $role = $this->roleWith('inventaris', ['asset.manage']);
        $actor = User::factory()->create();

        $user = $this->userWithRole($revoked, $role);
        $this->userWithRole($kept, $role, $user);

        app(TenantRoleAssignment::class)->revoke($user, $revoked, $actor);

        $this->assertDatabaseMissing('user_tenant_roles', [
            'user_id' => $user->id,
            'tenant_id' => $revoked->id,
        ]);

        $this->assertDatabaseHas('user_tenant_roles', [
            'user_id' => $user->id,
            'tenant_id' => $kept->id,
            'role_id' => $role->id,
        ]);

        $this->assertSame(1, UserTenantRole::query()->where('user_id', $user->id)->count());
    }

    public function test_revoking_then_granting_again_leaves_two_events_not_one(): void
    {
        $tenant = Tenant::factory()->create();
        $role = $this->roleWith('inventaris', ['asset.manage']);
        $actor = User::factory()->create();

        // Pemberian awal disiapkan factory tanpa peristiwa, mewakili keadaan
        // yang sudah berjalan sebelum pencabutan terjadi.
        $user = $this->userWithRole($tenant, $role);

        $assignment = app(TenantRoleAssignment::class);
        $assignment->revoke($user, $tenant, $actor);
        $assignment->grant($user, $tenant, $role, $actor);

        $events = UserTenantRoleEvent::query()
            ->where('user_id', $user->id)
            ->where('tenant_id', $tenant->id)
            ->orderBy('created_at')
            ->pluck('event')
            ->all();

        $this->assertSame(['revoked', 'reactivated'], $events);
    }

    public function test_a_first_grant_is_recorded_as_granted(): void
    {
        $tenant = Tenant::factory()->create();
        $role = $this->roleWith('inventaris', ['asset.manage']);
        $user = User::factory()->create();
        $actor = User::factory()->create();

        app(TenantRoleAssignment::class)->grant($user, $tenant, $role, $actor, 'pemberian pertama');

        $this->assertDatabaseHas('user_tenant_role_events', [
            'user_id' => $user->id,
            'tenant_id' => $tenant->id,
            'event' => 'granted',
            'actor_id' => $actor->id,
            'note' => 'pemberian pertama',
        ]);
    }

    public function test_changing_a_role_keeps_access_and_records_one_event(): void
    {
        $tenant = Tenant::factory()->create();
        $before = $this->roleWith('inventaris', ['asset.manage']);
        $after = $this->roleWith('auditor', ['audit.execute']);
        $actor = User::factory()->create();

        $user = $this->userWithRole($tenant, $before);

        app(TenantRoleAssignment::class)->changeRole($user, $tenant, $after, $actor);

        $this->assertDatabaseHas('user_tenant_roles', [
            'user_id' => $user->id,
            'tenant_id' => $tenant->id,
            'role_id' => $after->id,
        ]);

        $this->assertSame(1, UserTenantRoleEvent::query()->where('user_id', $user->id)->count());
        $this->assertDatabaseHas('user_tenant_role_events', [
            'user_id' => $user->id,
            'event' => 'role_changed',
            'role_id' => $after->id,
        ]);
    }

    public function test_a_second_role_in_the_same_tenant_is_refused(): void
    {
        $tenant = Tenant::factory()->create();
        $role = $this->roleWith('inventaris', ['asset.manage']);
        $other = $this->roleWith('auditor', ['audit.execute']);
        $actor = User::factory()->create();

        $user = $this->userWithRole($tenant, $role);

        $this->expectException(RoleAssignmentException::class);

        app(TenantRoleAssignment::class)->grant($user, $tenant, $other, $actor);
    }

    public function test_revoking_something_that_was_never_granted_is_refused(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->create();
        $actor = User::factory()->create();

        $this->expectException(RoleAssignmentException::class);

        app(TenantRoleAssignment::class)->revoke($user, $tenant, $actor);
    }
}
