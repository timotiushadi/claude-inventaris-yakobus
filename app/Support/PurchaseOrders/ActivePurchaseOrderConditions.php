<?php

namespace App\Support\PurchaseOrders;

use App\Models\Asset;
use App\Support\Assets\PendingModuleTransactionConditions;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * Implementasi sungguhan "aset dalam PO aktif" (BR-137, BR-170, G-71, G-195), checkpoint 6.5a. SATU-SATUNYA
 * pembaca pertanyaan itu: ia membaca penanda `assets.active_purchase_order_id` dari baris aset yang DIBERIKAN
 * pemanggil (K-1). Tidak ada kueri tambahan, tidak ada kunci, dan tidak ada efek samping, jadi aman dipanggil
 * di dalam transaksi pada baris yang sudah dikunci (`AssetMover::moveOne()`, `moveMany()`,
 * `cancelTransfer()`, `AssetLoanRecorder`, `InterTenantGrantor`, `AssetStatusChanger`, `MaintenanceRecorder`)
 * dan di luar transaksi sebagai petunjuk (Detail Aset, kartu scan, SCR-F01).
 *
 * Di jalur berkas pemanggil WAJIB memberi baris hasil `lockForUpdate` (penanda selalu terkini, juga di dalam
 * snapshot `moveMany`, G-128). JANGAN membaca keanggotaan PO dengan kunci bersama sesudah aset dikunci: itu
 * rawan deadlock (gap lock pada baris yang tidak ada; sisipan anak ber-FK memasang kunci bersama pada induk).
 *
 * Gagal keras (D-5): bila atribut tidak ada di model karena aset dimuat dengan daftar kolom (mis.
 * `with('asset:id,...')`) yang melupakan `active_purchase_order_id`, dilempar {@see LogicException}, bukan
 * diam-diam "false" yang melonggarkan larangan.
 *
 * Periode Stock Opname (Fase 7, BR-142) tetap jawaban "modul belum ada", diwarisi dari
 * {@see PendingModuleTransactionConditions}; `AssetTransactionConditionsGuardTest` memaksa penggantiannya
 * begitu tabel `stock_opname_periods` lahir.
 */
class ActivePurchaseOrderConditions extends PendingModuleTransactionConditions
{
    /**
     * @throws LogicException bila kolom `active_purchase_order_id` tidak ikut dimuat
     */
    public function isInActivePurchaseOrder(Asset $asset): bool
    {
        if (! array_key_exists('active_purchase_order_id', $asset->getAttributes())) {
            throw new LogicException(
                'Aset ['.($asset->getKey() ?? 'baru').'] dimuat tanpa kolom active_purchase_order_id; '
                .'pemuat dengan daftar kolom wajib menyertakannya (BR-137, K-1).'
            );
        }

        return $asset->getAttribute('active_purchase_order_id') !== null;
    }

    /**
     * Padanan KUERI dari {@see self::isInActivePurchaseOrder()} (BR-170, checkpoint 6.5b): SATU-SATUNYA predikat
     * "dalam PO aktif" per kueri (saringan Daftar Aset). Membaca penanda yang sama (K-1); tanpa subkueri ke PO.
     * Penanda hanya ada selama PO aktif (dipasang dan dilepas {@see PurchaseOrderLifecycle}), jadi Draft tidak
     * dihitung. Sengaja BUKAN bagian interface `AssetTransactionConditions` (dasar ±10 kelas anonim di test);
     * fake kontrak di container tidak memengaruhi saringan ini karena method-nya konkret.
     *
     * @param  Builder<Asset>  $assets  pembangun kueri aset (tabel `assets` tak beralias)
     * @return Builder<Asset>
     */
    public function constrainToActive(Builder $assets): Builder
    {
        return $assets->whereNotNull('assets.active_purchase_order_id');
    }
}
