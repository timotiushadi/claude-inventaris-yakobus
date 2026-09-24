<?php

namespace App\Contracts\MasterData;

use App\Support\MasterData\FixtureAssetUsageProvider;

/**
 * Angka pemakaian baris master oleh data aset (keputusan K-2 dan K-3 Fase 3,
 * pola ADR-0004 "Fixture Provider Boundary").
 *
 * Tabel aset baru lahir di Fase 4, padahal layar master Fase 3 sudah harus
 * menampilkan jumlah pemakaian dan menolak buang baris yang dipakai aset.
 * Selama itu jawabannya datang dari {@see FixtureAssetUsageProvider}; di
 * Fase 4 implementasi domain membaca tabel aset sungguhan tanpa kontrak ini
 * berubah.
 *
 * Kontrak sengaja umum (K-3 pilihan A): satu master dikenali dari nama
 * tabelnya, satu baris dikenali dari kunci alaminya (kode atau nama yang
 * stabil, bukan UUID yang berbeda di tiap database). Pemakaian antar-master
 * (misalnya satuan dipakai kategori) bukan urusan kontrak ini -- datanya
 * sudah ada di Fase 3 dan diperiksa langsung oleh model.
 */
interface AssetUsageProvider
{
    /**
     * Jumlah aset tenant aktif yang memakai satu baris master. Angka yang
     * tampil di layar master selalu tenant aktif saja (UI Blueprint §0.1).
     */
    public function countInActiveTenant(string $masterTable, string $naturalKey): int;

    /**
     * Jumlah pemakaian seluruh baris satu master di tenant aktif, dikunci
     * kunci alami. Baris yang tidak dipakai boleh tidak muncul (dibaca nol).
     *
     * @return array<string, int>
     */
    public function countsInActiveTenant(string $masterTable): array;

    /**
     * Apakah baris dipakai aset di tenant mana pun. Dipakai untuk menolak
     * buang (BR-09): baris master bersama yang dipakai aset tenant lain tetap
     * tidak boleh dibuang walau tenant aktif tidak memakainya.
     */
    public function isUsedInAnyTenant(string $masterTable, string $naturalKey): bool;
}
