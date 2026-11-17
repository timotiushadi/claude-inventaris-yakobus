<?php

namespace App\Policies;

use App\Models\FollowUpItem;
use App\Models\User;
use App\Support\Authorization\AbilityResolver;
use App\Support\FollowUps\FollowUpCloser;

/**
 * Wewenang atas Daftar Tindak Lanjut (SCR-G11, BR-45, FR-15, checkpoint 6.10a, DA-6.10-5). Tanpa kapabilitas baru (seed tetap 58 / 183):
 *  - {@see self::viewAny()} (daftar, dirangkai ke rute di 6.10b) dan {@see self::close()} (Tutup dengan catatan):
 *    `maintenance.followup.manage` DAN `maintenance.view` (pola G-225) -- hanya Inventaris; Admin tidak.
 *
 * Karena Gate disambungkan lewat `Gate::after` (ADR-0003), tiap method memeriksa kapabilitasnya SENDIRI, literal LANGSUNG di
 * badan method. Baris tenant lain sudah 404 oleh binding rute (TenantScope, ADR-0001). Aturan bisnis (sudah ditutup, catatan wajib)
 * ditegakkan {@see FollowUpCloser} (409/422), bukan di sini (403).
 */
class FollowUpItemPolicy
{
    public function __construct(protected AbilityResolver $abilityResolver) {}

    public function viewAny(User $user): bool
    {
        return $this->abilityResolver->has($user, 'maintenance.followup.manage') && $this->abilityResolver->has($user, 'maintenance.view');
    }

    public function close(User $user, FollowUpItem $item): bool
    {
        return $this->abilityResolver->has($user, 'maintenance.followup.manage') && $this->abilityResolver->has($user, 'maintenance.view');
    }
}
