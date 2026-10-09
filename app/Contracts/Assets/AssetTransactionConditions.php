<?php

namespace App\Contracts\Assets;

use App\Models\Asset;
use App\Support\Assets\PendingModuleTransactionConditions;

/**
 * Kondisi transaksi aset yang jawabannya hidup di modul yang belum ada
 * (G-71, checkpoint 5.1a): Purchase Order (Fase 6) dan Periode Stock Opname
 * (Fase 7). Pemindahan bertanya lewat kontrak ini supaya aturannya sudah
 * terpasang sebelum modulnya lahir; implementasi sementara
 * {@see PendingModuleTransactionConditions} menjawab "modul belum ada".
 *
 * Kontrak ini bukan penanda status: kondisinya ortogonal terhadap status aset
 * (BR-137, BR-44). Test penjaga `AssetTransactionConditionsGuardTest` GAGAL
 * begitu tabel modulnya lahir sementara implementasinya masih yang sementara.
 */
interface AssetTransactionConditions
{
    /**
     * Apakah aset berada dalam Purchase Order aktif (BR-137)? Dipanggil SETELAH
     * baris aset dikunci, supaya jawabannya tidak basi terhadap pemindahan lain.
     */
    public function isInActivePurchaseOrder(Asset $asset): bool;

    /**
     * Id Periode Stock Opname yang sedang berjalan di tenant itu (BR-142), atau
     * null bila tidak ada periode berjalan atau modulnya belum ada.
     */
    public function runningAuditPeriodId(string $tenantId): ?string;
}
