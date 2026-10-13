<?php

namespace App\Policies;

use App\Enums\InterTenantTransferStatus;
use App\Enums\InterTenantTransferType;
use App\Models\InterTenantTransfer;
use App\Models\User;
use App\Support\Authorization\AbilityResolver;
use App\Support\Tenancy\TenantContext;
use App\Support\Transfers\InterTenantGrantReceiver;

/**
 * Wewenang atas satu catatan Buku jenis Hibah di SISI ASAL (SCR-F12, checkpoint 5.6a, ADR-0012
 * butir 5, 6; G-171, G-173). Tanpa permission baru (matriks tetap 57/180):
 *
 *  - {@see self::viewGrantDocument()}: lihat dan cetak BA, sajikan berkas BA -- `asset.grant.inter-tenant`
 *    ATAU `asset.grant.sign` (Admin, Inventaris, Sie Sarpras, Romo);
 *  - {@see self::uploadGrantDocument()}: unggah BA final -- `asset.grant.final.upload` (Admin, Inventaris);
 *  - {@see self::cancelGrant()}: batal -- `asset.grant.inter-tenant` (default arsitek, G-173).
 *
 * Karena Gate disambungkan lewat `Gate::after` (ADR-0003), tiap method memeriksa kapabilitasnya
 * SENDIRI, lalu batasan sisi: hanya jenis Hibah dan hanya tenant ASAL (tenant aktif =
 * `from_tenant_id`). Sisi tujuan dan tenant ketiga tidak berwenang; pada rute mereka sudah 404
 * lebih dulu lewat binding `grant`. Aturan bisnis (hanya selama Diajukan, sekali unggah) ditegakkan
 * `InterTenantGrantor` (409), bukan di sini.
 *
 * Sisi TUJUAN (checkpoint 5.6b): {@see self::receiveGrant()} -- tombol Terima Hibah. Butuh `asset.manage` DAN
 * `asset.bulk-draft` (rute draft menuntut keduanya; Admin, Inventaris, Sie Sarpras), hanya jenis Hibah,
 * hanya tenant TUJUAN, dan hanya selama status Ditutup di Asal. Asal dan tenant ketiga tidak berwenang
 * (pada rute mereka sudah 404 lebih dulu lewat binding `incoming`). Aturan bisnis lain (tenant penerima aktif,
 * draft sudah ada) ditegakkan {@see InterTenantGrantReceiver}.
 */
class InterTenantTransferPolicy
{
    public function __construct(
        protected AbilityResolver $abilityResolver,
        protected TenantContext $context,
    ) {}

    public function viewGrantDocument(User $user, InterTenantTransfer $transfer): bool
    {
        return $this->isOriginGrant($transfer)
            && ($this->abilityResolver->has($user, 'asset.grant.inter-tenant') || $this->abilityResolver->has($user, 'asset.grant.sign'));
    }

    public function uploadGrantDocument(User $user, InterTenantTransfer $transfer): bool
    {
        return $this->isOriginGrant($transfer) && $this->abilityResolver->has($user, 'asset.grant.final.upload');
    }

    public function cancelGrant(User $user, InterTenantTransfer $transfer): bool
    {
        return $this->isOriginGrant($transfer) && $this->abilityResolver->has($user, 'asset.grant.inter-tenant');
    }

    public function receiveGrant(User $user, InterTenantTransfer $transfer): bool
    {
        $active = $this->context->idOrNull();

        return $transfer->type === InterTenantTransferType::Hibah
            && $active !== null
            && $transfer->to_tenant_id === $active
            && $transfer->status === InterTenantTransferStatus::DitutupDiAsal
            && $this->abilityResolver->has($user, 'asset.manage')
            && $this->abilityResolver->has($user, 'asset.bulk-draft');
    }

    /**
     * Jenis Hibah dan tenant aktif adalah tenant asal catatan itu.
     */
    protected function isOriginGrant(InterTenantTransfer $transfer): bool
    {
        $active = $this->context->idOrNull();

        return $transfer->type === InterTenantTransferType::Hibah
            && $active !== null
            && $transfer->from_tenant_id === $active;
    }
}
