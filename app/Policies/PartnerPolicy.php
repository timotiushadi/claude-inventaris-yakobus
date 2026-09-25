<?php

namespace App\Policies;

use App\Models\Partner;
use App\Models\User;
use App\Support\Authorization\AbilityResolver;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolePermissionSeeder;

/**
 * BR-152 -- "Kelola master Mitra (khusus Admin tenant SY)", checkpoint 3.5.
 *
 * `role_permissions` tidak dapat menyatakan batas per tenant (lihat catatan
 * di {@see RolePermissionSeeder}), jadi `master.partner.manage`
 * dipegang role `admin` di seluruh tenant. Policy ini menambahkan syarat
 * tenant aktif = SY di atasnya.
 *
 * Karena Gate disambungkan lewat `Gate::after` (ADR-0003), Policy diputuskan
 * lebih dulu daripada kepemilikan kapabilitas -- jadi method ini **wajib**
 * memeriksa sendiri kepemilikan `master.partner.manage` lewat
 * {@see AbilityResolver} sebelum menambahkan batasan tenant. Policy yang
 * hanya memeriksa tenant akan membuka akses bagi role yang sebenarnya tidak
 * memegang kapabilitas itu.
 *
 * Satu method `manage` dipakai untuk tambah, ubah, dan buang -- ketiganya
 * tunduk pada batasan yang sama, jadi tidak ada gunanya memisah `create`/
 * `update`/`delete`. Dipanggil baik dengan instans (`can:manage,partner`)
 * maupun dengan nama kelas (`can:manage,App\Models\Partner::class`, dipakai
 * rute tambah dan buang massal yang tidak mengikat satu baris).
 */
class PartnerPolicy
{
    public function __construct(
        protected AbilityResolver $abilityResolver,
        protected TenantContext $tenantContext,
    ) {}

    public function manage(User $user, ?Partner $partner = null): bool
    {
        if (! $this->abilityResolver->has($user, 'master.partner.manage')) {
            return false;
        }

        return $this->tenantContext->has() && $this->tenantContext->tenant()->code === 'SY';
    }
}
