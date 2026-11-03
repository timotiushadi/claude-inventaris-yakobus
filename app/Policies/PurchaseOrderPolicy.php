<?php

namespace App\Policies;

use App\Models\PurchaseOrder;
use App\Models\User;
use App\Support\Authorization\AbilityResolver;
use App\Support\PurchaseOrders\PurchaseOrderWriter;

/**
 * Wewenang atas Purchase Order (FR-13, BR-51, checkpoint 6.5a). Karena Gate disambungkan lewat `Gate::after`
 * (ADR-0003), tiap method memeriksa kapabilitasnya SENDIRI, literal LANGSUNG di badan method (penjaga
 * `PolicyCapabilityGuardTest`, G-214):
 *
 *  - {@see self::create()} dan {@see self::updateDraft()}: `po.create` DAN `maintenance.view` (pola G-225: yang
 *    menulis harus juga dapat melihat) -- Admin, Inventaris, Sie Sarpras;
 *  - {@see self::viewAny()} (Daftar PO, 6.5b) dan {@see self::view()}: `maintenance.view`.
 *
 * PO tenant lain sudah 404 oleh binding rute (TenantScope, ADR-0001). Aturan bisnis (hanya Draft, revisi) ditegakkan
 * {@see PurchaseOrderWriter} (409), bukan di sini (403). Batal PO (`po.cancel`) dan unggah
 * scan ber-TTD (`po.upload-signed`) menyusul di 6.6.
 */
class PurchaseOrderPolicy
{
    public function __construct(protected AbilityResolver $abilityResolver) {}

    public function create(User $user): bool
    {
        return $this->abilityResolver->has($user, 'po.create') && $this->abilityResolver->has($user, 'maintenance.view');
    }

    public function updateDraft(User $user, PurchaseOrder $order): bool
    {
        return $this->abilityResolver->has($user, 'po.create') && $this->abilityResolver->has($user, 'maintenance.view');
    }

    public function viewAny(User $user): bool
    {
        return $this->abilityResolver->has($user, 'maintenance.view');
    }

    public function view(User $user, PurchaseOrder $order): bool
    {
        return $this->abilityResolver->has($user, 'maintenance.view');
    }
}
