<?php

namespace App\Support\Portal;

use App\Enums\VendorWorkState;
use App\Models\VendorWorkItem;

/**
 * Jawaban pindai SCR-H03 (checkpoint 6.8b, ADR-0013 butir 3; m2: pindai = PENCARIAN, 200 dengan `result`; rute tulis memakai 404
 * `not_in_po`). Kode digolongkan murni; yang bukan nomor aset dijawab `not_asset_code` TANPA kueri apa pun ke aset atau baris PO.
 * Aset PO lain, aset tenant lain, dan nomor fiktif sama-sama `not_in_po` (tanpa oracle). Jawaban tidak memantulkan kode masukan.
 */
final class PortalScanPayload
{
    /** Batas panjang kode yang masih digolongkan; lebih panjang = bukan kode aset tanpa klasifikasi. */
    public const MAX_CODE_LENGTH = 256;

    /**
     * @return array{result: string, asset_number?: string, state?: string}
     */
    public static function resolve(PortalVisit $visit, string $code): array
    {
        if (mb_strlen($code) > self::MAX_CODE_LENGTH || PortalAssetLookup::assetNumber($code) === null) {
            return ['result' => 'not_asset_code'];
        }

        $row = PortalAssetLookup::row($visit, $code);

        if ($row === null) {
            return ['result' => 'not_in_po'];
        }

        $item = VendorWorkItem::query()->where('purchase_order_item_id', $row->id)->first(['id', 'finished_at']);

        return ['result' => 'in_po', 'asset_number' => $row->asset->asset_number, 'state' => VendorWorkState::of($item)->value];
    }
}
