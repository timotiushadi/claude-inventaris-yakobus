<?php

namespace App\Support\Assets;

use App\Contracts\Assets\AssetTransactionConditions;
use App\Models\Asset;

/**
 * Implementasi sementara {@see AssetTransactionConditions} (G-71, checkpoint
 * 5.1a): modul yang menjawabnya belum ada, jadi tidak melarang dan tidak
 * meminta konfirmasi.
 *
 * Tabel yang ditunggu: `purchase_orders` (Fase 6, BR-137) untuk
 * {@see self::isInActivePurchaseOrder()}, dan `stock_opname_periods` (Fase 7,
 * BR-142) untuk {@see self::runningAuditPeriodId()}. Begitu tabelnya lahir,
 * method terkait WAJIB diganti implementasi sungguhan; test penjaga
 * `AssetTransactionConditionsGuardTest` akan gagal sampai itu dilakukan.
 * Implementasi sungguhan juga wajib baca-saja (tanpa kunci, tanpa efek samping):
 * kontraknya dipanggil di luar transaksi sebagai petunjuk di Detail Aset.
 */
class PendingModuleTransactionConditions implements AssetTransactionConditions
{
    public function isInActivePurchaseOrder(Asset $asset): bool
    {
        return false;
    }

    public function runningAuditPeriodId(string $tenantId): ?string
    {
        return null;
    }
}
