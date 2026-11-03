<?php

namespace App\Support\PurchaseOrders;

use App\Contracts\Assets\AssetTransactionConditions;
use App\Models\Asset;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Support\Authorization\AbilityResolver;

/**
 * Blok "PO aktif aset ini" untuk Detail Aset (SCR-C03), checkpoint 6.5b (Q8): nomor PO dan tautan Detail PO HANYA
 * untuk pemegang `maintenance.view`; pemegang `asset.view` lain cukup melihat chip "Dalam PO Aktif" (dari payload
 * baris/detail, lewat {@see AssetTransactionConditions}). Daftar putih literal `{id, po_number}`; tanpa Mitra, status,
 * nilai, atau berkas. Satu kueri, hanya bila aset berpenanda (penanda dibaca lewat kontrak kondisi, BR-170).
 */
class AssetPurchaseOrderPayload
{
    public function __construct(
        protected AbilityResolver $abilities,
        protected AssetTransactionConditions $conditions,
    ) {}

    /**
     * @return array{id: string, po_number: string}|null
     */
    public function for(User $user, Asset $asset): ?array
    {
        if (! $this->abilities->has($user, 'maintenance.view') || ! $this->conditions->isInActivePurchaseOrder($asset)) {
            return null;
        }

        // TenantScope aktif: PO milik tenant lain tidak pernah ditemukan.
        $order = PurchaseOrder::query()->whereKey($asset->getAttribute('active_purchase_order_id'))->first(['id', 'po_number']);

        return $order === null ? null : ['id' => $order->id, 'po_number' => $order->po_number];
    }
}
