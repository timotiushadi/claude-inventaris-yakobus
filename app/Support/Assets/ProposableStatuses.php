<?php

namespace App\Support\Assets;

use App\Models\Asset;
use App\Models\MasterStatus;

/**
 * Status yang boleh DIUSULKAN vendor (checkpoint 6.9a, keputusan pemilik Q2 = A, 15 November 2026): sama dengan pilihan Ubah
 * Status manual ({@see ChangeableStatuses}), yaitu aktif, belum dibuang, dan BUKAN status milik proses
 * ({@see MasterStatus::isOwnedByProcess()}, BR-165); status aset sekarang tidak ditawarkan. Tanpa kolom master baru. SATU definisi
 * bersama penulis usul (`VendorWorkRecorder::propose()`), penyusun payload H05, dan petunjuk H04; jangan menulis aturan kedua.
 * Kelayakan saat Setujui diperiksa ulang oleh pemutus karena master dapat berubah sesudah diusulkan (DA-6.9-8).
 */
class ProposableStatuses
{
    /**
     * Apakah status ini boleh diusulkan (tanpa membandingkan dengan status sekarang aset). Null (tidak ditemukan) = tidak.
     */
    public static function isProposable(?MasterStatus $status): bool
    {
        return $status !== null
            && $status->is_active
            && ! $status->trashed()
            && ! $status->isOwnedByProcess();
    }

    /**
     * Daftar pilihan untuk satu aset, terurut nama: hanya `id` dan `name` (vendor tidak melihat penanda atau warna status).
     * Status aset sekarang dibaca dari kolom, bukan relasi, supaya pemanggil tidak memicu pemuatan relasi.
     *
     * @return array<int, array{id: string, name: string}>
     */
    public static function listFor(Asset $asset): array
    {
        return MasterStatus::query()->where('is_active', true)->orderBy('name')->get()
            ->reject(fn (MasterStatus $status): bool => $status->id === $asset->master_status_id || ! self::isProposable($status))
            ->map(fn (MasterStatus $status): array => ['id' => $status->id, 'name' => $status->name])
            ->values()->all();
    }
}
