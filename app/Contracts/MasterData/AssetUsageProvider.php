<?php

namespace App\Contracts\MasterData;

use App\Exceptions\TenantContextMissingException;
use App\Support\MasterData\EloquentAssetUsageProvider;

/**
 * Angka pemakaian baris master oleh data aset (BR-08, BR-09; keputusan K-2
 * dan K-3 Fase 3, pola ADR-0004 "Fixture Provider Boundary").
 *
 * Sejak checkpoint 4.5c jawabannya datang dari tabel aset sungguhan lewat
 * {@see EloquentAssetUsageProvider}; fixture Fase 3 sudah dipensiunkan.
 *
 * Satu master dikenali dari nama tabelnya dan satu baris dari id (UUID)-nya,
 * bukan kunci alami teks: mengganti nama atau kode tidak memutus hitungannya.
 * Pemakaian antar-master (misalnya satuan dipakai kategori) bukan urusan
 * kontrak ini -- diperiksa langsung oleh model.
 *
 * "Dipakai" berarti dipegang aset final atau baris komponen saat ini. Riwayat
 * status dan draf aset tidak dihitung.
 */
interface AssetUsageProvider
{
    /**
     * Jumlah aset tenant aktif yang memakai satu baris master. Angka yang
     * tampil di layar master selalu tenant aktif saja (UI Blueprint §0.1).
     *
     * @throws TenantContextMissingException tanpa tenant aktif
     */
    public function countInActiveTenant(string $masterTable, string $recordId): int;

    /**
     * Jumlah pemakaian seluruh baris satu master di tenant aktif, dikunci id
     * baris. Baris yang tidak dipakai tidak muncul (dibaca nol).
     *
     * @return array<string, int>
     *
     * @throws TenantContextMissingException tanpa tenant aktif
     */
    public function countsInActiveTenant(string $masterTable): array;

    /**
     * Apakah baris dipakai di tenant mana pun. Dipakai untuk menolak buang
     * (BR-09) dan mengunci kode/tipe (BR-03): baris master bersama yang
     * dipakai tenant lain tetap tidak boleh dibuang walau tenant aktif tidak
     * memakainya. Hanya ya/tidak -- angka tenant lain tidak pernah keluar
     * dari sini (ADR-0001).
     */
    public function isUsedInAnyTenant(string $masterTable, string $recordId): bool;
}
