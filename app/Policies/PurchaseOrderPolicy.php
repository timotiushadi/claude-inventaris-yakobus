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
 *  - {@see self::viewAny()} (Daftar PO, 6.5b) dan {@see self::view()}: `maintenance.view`;
 *  - {@see self::issue()} (unggah scan ber-TTD = Terbit, 6.6a): `po.upload-signed` DAN `maintenance.view` -- Admin,
 *    Inventaris; {@see self::cancel()}: `po.cancel` DAN `maintenance.view` -- Admin, Inventaris, Sie Sarpras;
 *  - {@see self::openWorkSession()}, {@see self::closeWorkSession()}, {@see self::reissueWorkSessionLink()} (Sesi Kerja
 *    Vendor, 6.7a, DA-13-4): `vendor.work-session.open` DAN `maintenance.view` (pola G-225) -- hanya Inventaris;
 *  - {@see self::decideStatusProposal()} (Setujui/Tolak usulan status vendor) dan {@see self::viewStatusProposals()} (tab Usulan Status
 *    dan foto vendor, 6.9b-2): `vendor.status-proposal.approve` DAN `maintenance.view` -- hanya Inventaris;
 *  - {@see self::complete()} (tombol cadangan Nyatakan Selesai) dan {@see self::issueConfirmation()} (Terbitkan Draft Konfirmasi, 6.11a):
 *    `maintenance.confirmation.issue` DAN `maintenance.view`; {@see self::uploadConfirmation()} (unggah scan Draft Konfirmasi ber-TTD = Tutup PO):
 *    `maintenance.confirmation.upload` DAN `maintenance.view` -- Admin dan Inventaris (PRD-07 tabel perubahan 6). Unduh scan Konfirmasi
 *    memakai {@see self::viewDocuments()};
 *  - {@see self::viewCrosscheck()} (tab Crosscheck, 6.11b): `vendor.crosscheck.view` DAN `maintenance.view` -- Admin, Inventaris, Sie Sarpras.
 *    Halaman cetak Draft Konfirmasi (6.11b) memakai {@see self::print()} (Blueprint SCR-G12: lihat bagi semua peran selain Auditor);
 *  - {@see self::recordPayment()} (Catat DAN Batalkan Pembayaran, 6.11c): `po.payment.record` DAN `maintenance.view` -- Admin, Inventaris,
 *    Bendahara; {@see self::viewPayments()} (tab, riwayat, unduh invoice): `po.payment.view` DAN `maintenance.view` -- ditambah Sie Sarpras
 *    dan Sekretariat (Romo dan Auditor tanpa akses);
 *  - {@see self::print()} (cetak, 6.6b) dan {@see self::viewDocuments()} (unduh penawaran dan scan ber-TTD):
 *    `maintenance.view` (semua peran kecuali Auditor). `po.sign-physical` tidak dipakai sistem.
 *
 * PO tenant lain sudah 404 oleh binding rute (TenantScope, ADR-0001). Aturan bisnis (status, revisi, kondisi aset)
 * ditegakkan {@see PurchaseOrderWriter} dan PurchaseOrderLifecycle (409/422), bukan di sini (403).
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

    public function issue(User $user, PurchaseOrder $order): bool
    {
        return $this->abilityResolver->has($user, 'po.upload-signed') && $this->abilityResolver->has($user, 'maintenance.view');
    }

    public function cancel(User $user, PurchaseOrder $order): bool
    {
        return $this->abilityResolver->has($user, 'po.cancel') && $this->abilityResolver->has($user, 'maintenance.view');
    }

    public function complete(User $user, PurchaseOrder $order): bool
    {
        return $this->abilityResolver->has($user, 'maintenance.confirmation.issue') && $this->abilityResolver->has($user, 'maintenance.view');
    }

    public function issueConfirmation(User $user, PurchaseOrder $order): bool
    {
        return $this->abilityResolver->has($user, 'maintenance.confirmation.issue') && $this->abilityResolver->has($user, 'maintenance.view');
    }

    public function uploadConfirmation(User $user, PurchaseOrder $order): bool
    {
        return $this->abilityResolver->has($user, 'maintenance.confirmation.upload') && $this->abilityResolver->has($user, 'maintenance.view');
    }

    public function viewCrosscheck(User $user, PurchaseOrder $order): bool
    {
        return $this->abilityResolver->has($user, 'vendor.crosscheck.view') && $this->abilityResolver->has($user, 'maintenance.view');
    }

    public function print(User $user, PurchaseOrder $order): bool
    {
        return $this->abilityResolver->has($user, 'maintenance.view');
    }

    public function viewDocuments(User $user, PurchaseOrder $order): bool
    {
        return $this->abilityResolver->has($user, 'maintenance.view');
    }

    public function openWorkSession(User $user, PurchaseOrder $order): bool
    {
        return $this->abilityResolver->has($user, 'vendor.work-session.open') && $this->abilityResolver->has($user, 'maintenance.view');
    }

    public function closeWorkSession(User $user, PurchaseOrder $order): bool
    {
        return $this->abilityResolver->has($user, 'vendor.work-session.open') && $this->abilityResolver->has($user, 'maintenance.view');
    }

    public function reissueWorkSessionLink(User $user, PurchaseOrder $order): bool
    {
        return $this->abilityResolver->has($user, 'vendor.work-session.open') && $this->abilityResolver->has($user, 'maintenance.view');
    }

    public function decideStatusProposal(User $user, PurchaseOrder $order): bool
    {
        return $this->abilityResolver->has($user, 'vendor.status-proposal.approve') && $this->abilityResolver->has($user, 'maintenance.view');
    }

    public function viewStatusProposals(User $user, PurchaseOrder $order): bool
    {
        return $this->abilityResolver->has($user, 'vendor.status-proposal.approve') && $this->abilityResolver->has($user, 'maintenance.view');
    }

    public function recordPayment(User $user, PurchaseOrder $order): bool
    {
        return $this->abilityResolver->has($user, 'po.payment.record') && $this->abilityResolver->has($user, 'maintenance.view');
    }

    public function viewPayments(User $user, PurchaseOrder $order): bool
    {
        return $this->abilityResolver->has($user, 'po.payment.view') && $this->abilityResolver->has($user, 'maintenance.view');
    }
}
