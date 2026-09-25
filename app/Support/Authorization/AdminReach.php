<?php

namespace App\Support\Authorization;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Jangkauan Admin di layar Pengguna & Akses (PRD-10 § Jangkauan Admin,
 * checkpoint 3.8) -- satu-satunya tempat yang menjawab "tenant mana yang
 * boleh disentuh Admin ini lewat SCR-M01-M05".
 *
 * Beda dengan {@see AbilityResolver}: kelas itu memeriksa kapabilitas pada
 * tenant AKTIF saja. Layar Pengguna & Akses justru dikecualikan dari batasan
 * itu -- Admin boleh memberi/mencabut/mengganti role di tenant mana pun
 * tempat ia SENDIRI memegang role Admin, tanpa pindah tenant aktif dulu
 * (BR-167 pengecualian tertulis, diubah 16 September 2026). Wewenang
 * diperiksa terhadap tenant SASARAN, bukan tenant aktif -- karena itu kelas
 * ini query langsung ke `user_tenant_roles` tanpa lewat TenantContext.
 *
 * Kelas ini tidak memeriksa apakah pemanggil memegang kapabilitas
 * `user-role.manage` sama sekali -- itu tetap lapis pertama (Gate lewat
 * AbilityResolver pada tenant aktif, dipasang di rute `can:user-role.manage`).
 * Kelas ini hanya lapis kedua: dari tenant yang boleh disentuh.
 */
class AdminReach
{
    /**
     * Tenant tempat pengguna ini sendiri memegang role Admin, terurut kode.
     *
     * @return Collection<int, Tenant>
     */
    public function tenants(User $user): Collection
    {
        return Tenant::query()
            ->where('is_active', true)
            ->whereIn('id', DB::table('user_tenant_roles')
                ->join('roles', 'roles.id', '=', 'user_tenant_roles.role_id')
                ->where('user_tenant_roles.user_id', $user->id)
                ->where('roles.code', 'admin')
                ->select('user_tenant_roles.tenant_id'))
            ->orderBy('code')
            ->get();
    }

    /**
     * Apakah pengguna ini memegang role Admin pada satu tenant sasaran.
     */
    public function hasReachOver(User $user, Tenant $tenant): bool
    {
        return DB::table('user_tenant_roles')
            ->join('roles', 'roles.id', '=', 'user_tenant_roles.role_id')
            ->where('user_tenant_roles.user_id', $user->id)
            ->where('user_tenant_roles.tenant_id', $tenant->id)
            ->where('roles.code', 'admin')
            ->exists();
    }

    /**
     * Nonaktifkan/Aktifkan Kembali Akun (SCR-M04) hanya boleh bila Admin ini
     * memegang role Admin di SELURUH tenant tempat pengguna sasaran punya
     * baris akses (PRD-10 § Jangkauan Admin) -- penonaktifan menghapus akses
     * di semua tenant sekaligus, jadi Admin yang mengizinkannya wajib
     * berwenang penuh atas seluruhnya, bukan sebagian.
     *
     * Pengguna sasaran yang belum punya baris akses sama sekali (akun baru,
     * belum diberi role) selalu lolos -- himpunan tenant-nya kosong, jadi
     * tidak ada tenant yang jangkauannya bisa gagal diperiksa.
     */
    public function hasReachOverAllTenantsOf(User $admin, User $targetUser): bool
    {
        $targetTenantIds = DB::table('user_tenant_roles')
            ->where('user_id', $targetUser->id)
            ->pluck('tenant_id');

        if ($targetTenantIds->isEmpty()) {
            return true;
        }

        $adminTenantIds = DB::table('user_tenant_roles')
            ->join('roles', 'roles.id', '=', 'user_tenant_roles.role_id')
            ->where('user_tenant_roles.user_id', $admin->id)
            ->where('roles.code', 'admin')
            ->pluck('user_tenant_roles.tenant_id');

        return $targetTenantIds->diff($adminTenantIds)->isEmpty();
    }

    /**
     * Role sistem (7 baris tetap) yang boleh dipilih di SCR-M03/SCR-M05 --
     * tidak disaring oleh jangkauan tenant, seluruh role tersedia di tenant
     * mana pun (FR-21 Batasan).
     *
     * @return Collection<int, Role>
     */
    public function assignableRoles(): Collection
    {
        return Role::query()->orderBy('name')->get();
    }
}
