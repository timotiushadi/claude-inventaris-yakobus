<?php

namespace App\Policies;

use App\Models\Asset;
use App\Models\User;
use App\Support\Assets\AssetEditor;
use App\Support\Assets\AssetMover;
use App\Support\Assets\AssetStatusChanger;
use App\Support\Authorization\AbilityResolver;

/**
 * Wewenang atas satu aset: `changeStatus` (SCR-C16, checkpoint 4.4a),
 * `update` (SCR-C11, checkpoint 4.4b), dan `manageChildItems` (Item Anak,
 * checkpoint 4.5a); melihat aset memakai kapabilitas langsung lewat
 * middleware `can:asset.view`.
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
     * Melihat satu aset (kartu hasil scan SCR-D01, checkpoint 4.6): kapabilitas
     * `asset.view`, diperiksa di sini karena Policy diputuskan sebelum
     * Gate::after (ADR-0003). Aset tenant lain sudah 404 oleh binding rute.
     */
    public function view(User $user, Asset $asset): bool
    {
        return $this->abilityResolver->has($user, 'asset.view');
    }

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

    /**
     * Tambah, ubah, dan tuntaskan Item Anak (FR-07, checkpoint 4.5a): cukup
     * kapabilitas `asset.child-item.manage` (Admin, Inventaris, Sie Sarpras;
     * PRD-10), diperiksa di sini karena Policy diputuskan sebelum Gate::after
     * (ADR-0003). Aset milik tenant lain sudah 404 oleh binding rute. Aset
     * berstatus milik proses tetap ditolak, tetapi oleh penulisnya
     * (`ChildItemEditor`, `ChildItemSettler`: galat validasi 422 pada field
     * `asset`), bukan di sini (403), sama dengan Ubah Status dan Edit Aset.
     * Membaca daftar Item Anak mengikuti `asset.view`.
     */
    public function manageChildItems(User $user, Asset $asset): bool
    {
        return $this->abilityResolver->has($user, 'asset.child-item.manage');
    }

    /**
     * Membuat dan mengubah Jadwal Pemeliharaan (FR-12 Jalur A, checkpoint 6.2a): kapabilitas
     * `asset.manage` (Admin, Inventaris, Sie Sarpras; PRD-10) DAN `maintenance.view` (keputusan
     * pemilik 25 Okt 2026: yang menulis harus juga dapat melihat jadwalnya), keduanya diperiksa di
     * sini karena Policy diputuskan sebelum Gate::after (ADR-0003). BUKAN `asset.child-item.manage`:
     * ketiga role memegang keduanya, tetapi kapabilitas Item Anak bisa diberikan terpisah. Aset tenant lain sudah 404 oleh binding
     * rute; aset berstatus milik proses ditolak `MaintenanceScheduleEditor` (422), bukan di sini.
     */
    public function manageMaintenanceSchedule(User $user, Asset $asset): bool
    {
        return $this->abilityResolver->has($user, 'asset.manage') && $this->abilityResolver->has($user, 'maintenance.view');
    }

    /**
     * Mencatat pemeliharaan internal (FR-12 Jalur A, checkpoint 6.3a): kapabilitas
     * `maintenance.record-without-vendor` (Admin, Inventaris, Sie Sarpras; PRD-10) DAN `maintenance.view`
     * (pola 6.2a: yang menulis harus juga dapat melihat riwayatnya), keduanya diperiksa di sini karena
     * Policy diputuskan sebelum Gate::after (ADR-0003). Aset tenant lain sudah 404 oleh binding rute;
     * aset berstatus milik proses ditolak `MaintenanceRecorder` (422), bukan di sini (403).
     */
    public function recordMaintenance(User $user, Asset $asset): bool
    {
        return $this->abilityResolver->has($user, 'maintenance.record-without-vendor') && $this->abilityResolver->has($user, 'maintenance.view');
    }

    /**
     * Memindahkan aset secara permanen (SCR-F02, checkpoint 5.1a): cukup
     * kapabilitas `asset.move` (Admin, Inventaris, Sie Sarpras; PRD-10),
     * diperiksa di sini karena Policy diputuskan sebelum Gate::after
     * (ADR-0003). Aset milik tenant lain sudah 404 oleh binding rute. Aturan
     * bisnis -- status yang mengunci transaksi, sedang dipinjam, PO aktif,
     * tujuan tidak sah -- ditegakkan {@see AssetMover} sebagai galat validasi
     * 422, bukan di sini (403), sama dengan Ubah Status dan Edit Aset (G-20).
     */
    public function move(User $user, Asset $asset): bool
    {
        return $this->abilityResolver->has($user, 'asset.move');
    }

    /**
     * Mencatat peminjaman dan pengembalian aset (SCR-F04/F05/F06, checkpoint 5.4a):
     * satu kapabilitas `asset.loan.record` (Admin, Inventaris, Sie Sarpras; PRD-10)
     * untuk KEDUA aksi, diperiksa di sini karena Policy diputuskan sebelum
     * Gate::after (ADR-0003). Aset milik tenant lain sudah 404 oleh binding rute.
     * Aturan bisnis -- sudah dipinjam, status mengunci, PO aktif -- ditegakkan
     * `AssetLoanRecorder` sebagai 409/422, bukan di sini (403).
     */
    public function recordLoan(User $user, Asset $asset): bool
    {
        return $this->abilityResolver->has($user, 'asset.loan.record');
    }

    /**
     * Mengajukan Hibah Antar Tenant (SCR-F08, checkpoint 5.6a): kapabilitas
     * `asset.grant.inter-tenant` (Admin, Inventaris; PRD-10), diperiksa di sini karena Policy
     * diputuskan sebelum Gate::after (ADR-0003). Aset milik tenant lain sudah 404 oleh binding
     * rute. Larangan bisnis -- status, dipinjam, PO, hibah lain -- ditegakkan `InterTenantGrantor`
     * (409/422), bukan di sini (403).
     */
    public function grant(User $user, Asset $asset): bool
    {
        return $this->abilityResolver->has($user, 'asset.grant.inter-tenant');
    }
}
