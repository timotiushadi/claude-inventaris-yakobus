<?php

namespace App\Support\PurchaseOrders;

use App\Exceptions\PurchaseOrderException;
use App\Models\Asset;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;

/**
 * Petunjuk layar "mengapa PO ini belum dapat diterbitkan" (SCR-G06/G08, checkpoint 6.6b, Q8): BACA-SAJA, tanpa kunci,
 * jumlah kueri konstan terhadap banyak aset ({@see PurchaseOrderLifecycle::issueBlockers()}). Petunjuk bisa basi;
 * penentu akhir tetap penulis berkunci. Tidak menulis aturan baru: aturan bisnis ada di Lifecycle.
 *
 * URUTAN PEMILIHAN meniru jalur berkunci (`transitionLocked`): `assertClaimable()` memeriksa SEMUA aset lebih dulu
 * (klaim PO aktif lain), baru `guardTransition()` per aset, lalu Mitra. Maka: (1) aset PERTAMA (urutan kunci
 * {@see PurchaseOrderRules::sortedAssetIds()}) dengan alasan `asset_in_active_po`; (2) bila tak ada, aset pertama
 * dengan alasan lain; (3) bila tak ada, Mitra ({@see PurchaseOrderLifecycle::mitraBlockingReason()}). Teks dibangun
 * {@see PurchaseOrderException::messageWithAsset()}, sama persis dengan pesan penolakan server.
 *
 * Syarat relasi: `mitra` dan `items.asset` dimuat PENUH (kolom `active_purchase_order_id`, `master_status_id`,
 * `is_on_loan` dibutuhkan `issueBlockers()`, yang melempar `LogicException` bila tidak termuat).
 */
class PurchaseOrderIssueHint
{
    public function __construct(protected PurchaseOrderLifecycle $lifecycle) {}

    /**
     * Teks alasan penghalang pertama, atau null bila PO siap diterbitkan menurut keadaan saat ini.
     */
    public function firstBlocker(PurchaseOrder $order): ?string
    {
        /** @var array<string, Asset> $assets */
        $assets = [];

        foreach ($order->items as $item) {
            /** @var PurchaseOrderItem $item */
            $assets[strtolower((string) $item->asset->id)] = $item->asset;
        }

        // Urutan masukan = urutan kunci jalur berkunci; `issueBlockers()` melaporkan menurut urutan masukan.
        $ordered = array_map(fn (string $id): Asset => $assets[$id], PurchaseOrderRules::sortedAssetIds(array_keys($assets)));
        $blockers = $this->lifecycle->issueBlockers($ordered);

        if ($blockers !== []) {
            $claimed = array_search(PurchaseOrderException::REASON_ASSET_IN_ACTIVE_PO, $blockers, true);
            $assetId = $claimed !== false ? (string) $claimed : (string) array_key_first($blockers);
            $asset = $assets[strtolower($assetId)];

            return PurchaseOrderException::messageWithAsset($blockers[$assetId], $asset->asset_number);
        }

        $mitra = PurchaseOrderLifecycle::mitraBlockingReason($order->mitra);

        return $mitra === null ? null : PurchaseOrderException::messageWithAsset($mitra, null);
    }
}
