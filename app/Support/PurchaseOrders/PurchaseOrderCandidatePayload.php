<?php

namespace App\Support\PurchaseOrders;

use App\Exceptions\PurchaseOrderException;
use App\Models\Asset;

/**
 * SATU-SATUNYA bentuk kandidat aset untuk form PO (checkpoint 6.5b, G-275 dst.): dipakai tiga pintu masuk (baris
 * `?ids[]=` dari Rekomendasi, kotak cari `asset_candidates`, dan hasil scan QR). Daftar putih literal
 * `{asset_id, asset_number, name, room, blocked_reason}`; tidak boleh ada bentuk kedua.
 *
 * `blocked_reason` = teks petunjuk dari {@see PurchaseOrderWriter::draftBlockingReason()} (aturan SATU sumber dengan
 * penulis Draft) lewat {@see PurchaseOrderException::messageFor()}; null bila aset boleh masuk. Aset terhalang TETAP
 * dikembalikan: yang memutuskan saat simpan adalah penulis atas baris terkunci (default arsitek S6).
 *
 * Syarat pemanggil: aset dimuat PENUH (bukan daftar kolom) supaya `active_purchase_order_id` ada (kontrak
 * `AssetTransactionConditions` melempar bila tidak), dengan relasi `item`, `location`, dan `status`
 * ({@see self::RELATIONS}).
 */
class PurchaseOrderCandidatePayload
{
    /** Relasi yang wajib dimuat pemanggil (tanpa N+1). */
    public const RELATIONS = ['item', 'location', 'status'];

    public function __construct(protected PurchaseOrderWriter $writer) {}

    /**
     * @return array{asset_id: string, asset_number: string, name: string, room: string, blocked_reason: string|null}
     */
    public function row(Asset $asset): array
    {
        $reason = $this->writer->draftBlockingReason($asset, $asset->status);

        return [
            'asset_id' => $asset->id,
            'asset_number' => $asset->asset_number,
            'name' => $asset->item->name,
            'room' => "{$asset->location->room_number} · {$asset->location->name}",
            'blocked_reason' => $reason === null ? null : PurchaseOrderException::messageFor($reason),
        ];
    }
}
