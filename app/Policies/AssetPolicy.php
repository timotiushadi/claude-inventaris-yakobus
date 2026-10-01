<?php

namespace App\Policies;

use App\Models\Asset;
use App\Models\User;
use App\Support\Assets\AssetEditor;
use App\Support\Assets\AssetStatusChanger;
use App\Support\Authorization\AbilityResolver;

/**
 * Wewenang atas satu aset: `changeStatus` (SCR-C16, checkpoint 4.4a) dan
 * `update` (SCR-C11, checkpoint 4.4b); melihat aset memakai kapabilitas
 * langsung lewat middleware `can:asset.view`.
 *
 * Karena Gate disambungkan lewat `Gate::after` (ADR-0003), Policy
 * diputuskan lebih dulu daripada kepemilikan kapabilitas -- jadi method di
 * sini **wajib** memeriksa sendiri kapabilitasnya lewat {@see AbilityResolver}
 * (pola {@see PartnerPolicy}). Policy hanya memutuskan wewenang; aturan
 * bisnis (mis. aset yang dipegang proses resminya) ditegakkan
 * {@see AssetStatusChanger}.
 */
class AssetPolicy
{
    public function __construct(
        protected AbilityResolver $abilityResolver,
    ) {}

    /**
     * Ubah status manual di luar audit (PRD-02 "Wewenang", PRD-10): cukup
     * kapabilitas `asset.status.update-outside-audit`. Aset berstatus milik
     * proses tetap ditolak, tetapi oleh {@see AssetStatusChanger} (galat
     * validasi 422), bukan di sini (403).
     */
    public function changeStatus(User $user, Asset $asset): bool
    {
        return $this->abilityResolver->has($user, 'asset.status.update-outside-audit');
    }

    /**
     * Ubah data aset (SCR-C11, checkpoint 4.4b): cukup kapabilitas
     * `asset.manage` (Admin, Inventaris, Sie Sarpras; PRD-10). Kapabilitasnya
     * diperiksa di sini karena Policy diputuskan sebelum Gate::after
     * (ADR-0003). Batasan bisnis -- status milik proses, data kedaluwarsa --
     * ditegakkan {@see AssetEditor} (422), bukan di sini (403).
     */
    public function update(User $user, Asset $asset): bool
    {
        return $this->abilityResolver->has($user, 'asset.manage');
    }
}
