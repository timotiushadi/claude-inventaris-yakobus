<?php

namespace App\Support\Authorization;

use App\Models\Tenant;
use App\Models\User;

/**
 * PRD-10 § Jangkauan Admin pada Layar Pengguna & Akses, checkpoint 3.8.
 *
 * Bukan Policy Eloquent biasa seperti {@see PartnerPolicy} -- tidak ada satu
 * model yang menjadi subjeknya (beri role menyasar pasangan tenant+role yang
 * belum tentu ada barisnya). Kelas ini disuntik langsung ke controller dan
 * FormRequest, dipanggil manual (`abort_unless`), bukan lewat `can:` di rute
 * atau `Gate::after`.
 *
 * Gerbang pertama -- kepemilikan kapabilitas `user-role.manage` pada tenant
 * AKTIF -- tetap dipasang di rute lewat `can:user-role.manage` seperti modul
 * lain (mengandalkan `Gate::after`, ADR-0003); kelas ini murni gerbang KEDUA:
 * dari tenant SASARAN yang boleh disentuh, lewat {@see AdminReach} (BR-167
 * pengecualian tertulis -- diperiksa terhadap tenant sasaran, bukan aktif).
 *
 * `manageRoleIn` menjaga beri/ganti/cabut role pada satu tenant.
 * `changeAccountStatus` menjaga Nonaktifkan/Aktifkan Kembali Akun.
 */
class UserAccessPolicy
{
    public function __construct(
        protected AbilityResolver $abilityResolver,
        protected AdminReach $adminReach,
    ) {}

    public function manageRoleIn(User $user, Tenant $tenant): bool
    {
        if (! $this->abilityResolver->has($user, 'user-role.manage')) {
            return false;
        }

        return $this->adminReach->hasReachOver($user, $tenant);
    }

    public function changeAccountStatus(User $user, User $targetUser): bool
    {
        if (! $this->abilityResolver->has($user, 'user-role.manage')) {
            return false;
        }

        return $this->adminReach->hasReachOverAllTenantsOf($user, $targetUser);
    }
}
