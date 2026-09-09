<?php

namespace Tests\Feature\Schema;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ADR-0002 mensyaratkan satu role per pengguna per tenant. Constraint
 * UNIQUE(user_id, tenant_id) pada user_tenant_roles adalah wujud aturan itu di
 * database — bukan sekadar validasi form yang dapat dilewati seeder atau impor.
 *
 * Test ini ditulis sebelum migration-nya ada, sesuai ADR-0001: isolasi dan
 * batasan akses diuji, bukan diasumsikan.
 */
class TenantRoleConstraintTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_cannot_hold_two_roles_in_the_same_tenant(): void
    {
        $user = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $firstRole = Role::factory()->create(['code' => 'inventaris']);
        $secondRole = Role::factory()->create(['code' => 'bendahara']);

        DB::table('user_tenant_roles')->insert([
            'id' => (string) Str::uuid7(),
            'user_id' => $user->id,
            'tenant_id' => $tenant->id,
            'role_id' => $firstRole->id,
            'granted_at' => now(),
            'granted_by' => $user->id,
        ]);

        $this->expectException(QueryException::class);

        DB::table('user_tenant_roles')->insert([
            'id' => (string) Str::uuid7(),
            'user_id' => $user->id,
            'tenant_id' => $tenant->id,
            'role_id' => $secondRole->id,
            'granted_at' => now(),
            'granted_by' => $user->id,
        ]);
    }

    public function test_a_user_may_hold_a_role_in_each_tenant(): void
    {
        $user = User::factory()->create();
        $role = Role::factory()->create(['code' => 'inventaris']);

        foreach (Tenant::factory()->count(3)->create() as $tenant) {
            DB::table('user_tenant_roles')->insert([
                'id' => (string) Str::uuid7(),
                'user_id' => $user->id,
                'tenant_id' => $tenant->id,
                'role_id' => $role->id,
                'granted_at' => now(),
                'granted_by' => $user->id,
            ]);
        }

        $this->assertSame(3, DB::table('user_tenant_roles')->where('user_id', $user->id)->count());
    }
}
