<?php

namespace App\Support\Tenancy;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Satu-satunya tempat yang menjawab "pengguna ini berhak atas tenant mana".
 *
 * Hak akses lahir hanya dari baris eksplisit di `user_tenant_roles` (BR-167).
 * Tidak ada pewarisan dari hierarki tenant, dan tidak ada role yang otomatis
 * berlaku di tenant lain — termasuk untuk pengguna Paroki (BR-59, BR-60).
 *
 * Dipakai ulang oleh middleware ResolveTenantContext, layar pemilihan tenant
 * (2.6), dan tenant switcher (2.7). Role apa yang dipegang bukan urusan kelas
 * ini; itu milik AbilityResolver di checkpoint RBAC (ADR-0003).
 */
class TenantAccess
{
    /**
     * Tenant yang boleh dimasuki pengguna, terurut kode agar tampilannya stabil.
     *
     * Akun nonaktif tidak mendapat tenant apa pun: menonaktifkan akun mencabut
     * seluruh akses sekaligus (PRD-10 §Pencabutan). Pengecekan ini di sini,
     * bukan menunggu pengerasan autentikasi di checkpoint 2.5, supaya tidak ada
     * jendela di mana akun mati masih memegang tenant aktif.
     *
     * @return Collection<int, Tenant>
     */
    public function grantedTenants(User $user): Collection
    {
        if (! $user->is_active) {
            /** @var Collection<int, Tenant> $none */
            $none = new Collection;

            return $none;
        }

        return Tenant::query()
            ->where('is_active', true)
            ->whereHas('userTenantRoles', fn ($query) => $query->where('user_id', $user->id))
            ->orderBy('code')
            ->get();
    }

    /**
     * Tenant yang boleh dimasuki pengguna, dengan role pengguna di tiap tenant
     * ikut termuat — dipakai kartu SCR-A02 (checkpoint 2.6). Query dasarnya
     * sama dengan grantedTenants(), hanya menambah eager load relasi role agar
     * layar tidak perlu query N+1 per kartu.
     *
     * @return Collection<int, Tenant>
     */
    public function grantedTenantsWithRole(User $user): Collection
    {
        if (! $user->is_active) {
            /** @var Collection<int, Tenant> $none */
            $none = new Collection;

            return $none;
        }

        return Tenant::query()
            ->where('is_active', true)
            ->whereHas('userTenantRoles', fn ($query) => $query->where('user_id', $user->id))
            ->with(['userTenantRoles' => fn ($query) => $query->where('user_id', $user->id)->with('role')])
            ->orderBy('code')
            ->get();
    }

    /**
     * Apakah pengguna berhak atas satu tenant tertentu.
     */
    public function hasAccess(User $user, string $tenantId): bool
    {
        if (! $user->is_active) {
            return false;
        }

        return Tenant::query()
            ->whereKey($tenantId)
            ->where('is_active', true)
            ->whereHas('userTenantRoles', fn ($query) => $query->where('user_id', $user->id))
            ->exists();
    }
}
