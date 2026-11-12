<?php

namespace App\Support\Portal;

use App\Models\PurchaseOrderItem;
use App\Support\Scan\ScanCodeResolver;

/**
 * Satu-satunya pencari aset di antara baris PO sesi portal (checkpoint 6.8b, ADR-0013 butir 3, DA-6.8b-6, rencana §4.5). Kode
 * digolongkan murni lewat {@see ScanCodeResolver::classify()} (tanpa query); yang bukan nomor aset TIDAK menyentuh basis data.
 * Pencarian HANYA di baris PO milik kunjungan ini (dalam `TenantScope`): aset PO lain, aset tenant lain, dan nomor fiktif
 * sama-sama `null`, tanpa pembeda yang bisa dipakai menebak keberadaan aset.
 */
final class PortalAssetLookup
{
    /**
     * Nomor aset kanonik (huruf besar) dari kode, atau null bila bukan nomor aset. Tanpa query.
     */
    public static function assetNumber(string $code): ?string
    {
        $class = ScanCodeResolver::classify($code);

        return $class['kind'] === ScanCodeResolver::CLASS_ASSET_NUMBER ? $class['value'] : null;
    }

    /**
     * Baris PO kunjungan ini untuk nomor aset itu (aset, jenis barang, dan ruangan dimuat), atau null.
     */
    public static function row(PortalVisit $visit, string $code): ?PurchaseOrderItem
    {
        $number = self::assetNumber($code);

        if ($number === null) {
            return null;
        }

        return PurchaseOrderItem::query()
            ->where('purchase_order_id', $visit->order->id)
            ->whereHas('asset', fn ($asset) => $asset->where('asset_number', $number))
            ->with(['asset.item:id,name', 'asset.location'])
            ->first();
    }
}
