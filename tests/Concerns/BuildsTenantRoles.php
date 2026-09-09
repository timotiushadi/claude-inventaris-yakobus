<?php

namespace Tests\Concerns;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use Illuminate\Support\Facades\DB;

/**
 * Perkakas bersama test RBAC: menyusun role beserta kapabilitasnya dan memberi
 * pengguna satu baris role per tenant, sepola seeder matriks kewenangan.
 *
 * Dipakai bersama supaya bentuk data uji sama di seluruh test 2.4; kalau bentuk
 * matriksnya berubah, satu berkas ini yang menyesuaikan.
 */
trait BuildsTenantRoles
{
    /**
     * Role beserta kapabilitas yang dibawanya.
     *
     * @param  list<string>  $codes
     */
    protected function roleWith(string $code, array $codes): Role
    {
        $role = Role::factory()->create(['code' => $code]);

        foreach ($codes as $permissionCode) {
            $permission = Permission::query()->firstOrCreate(
                ['code' => $permissionCode],
                ['group_name' => 'Uji', 'description' => null],
            );

            DB::table('role_permissions')->insert([
                'role_id' => $role->id,
                'permission_id' => $permission->id,
            ]);
        }

        return $role;
    }

    /**
     * Pengguna dengan satu baris role eksplisit di satu tenant (BR-167).
     */
    protected function userWithRole(Tenant $tenant, Role $role, ?User $user = null): User
    {
        $user ??= User::factory()->create();

        UserTenantRole::factory()->create([
            'user_id' => $user->id,
            'tenant_id' => $tenant->id,
            'role_id' => $role->id,
            'granted_by' => $user->id,
        ]);

        return $user;
    }
}
