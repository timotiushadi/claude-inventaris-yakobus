<?php

namespace App\Support\Portal;

use App\Enums\VendorWorkPhotoKind;
use App\Enums\VendorWorkState;
use App\Models\VendorStatusProposal;
use App\Models\VendorWorkItem;
use App\Models\VendorWorkPhoto;
use App\Support\VendorWork\VendorWorkRecorder;

/**
 * Payload SCR-H04 (satu aset yang dikerjakan vendor; checkpoint 6.8b, ADR-0013 butir 14-19): daftar putih berupa larik literal,
 * jumlah kueri tetap. Petunjuk tombol (`can.*`, `finish_blocked_reason`) dihitung oleh FUNGSI MURNI penulis
 * ({@see VendorWorkRecorder}, M5; sejak 6.9b-2 juga `can.propose` dan `propose_blocked_reason`): satu sumber dengan aturan penolakan; hanya petunjuk, penentu tetap penulis atas baris terkunci.
 * TANPA id PO/aset/baris/tenant, nama tenant, harga, catatan baris PO, `problem_description`, SPK, pelaku, sidik, dan jalur
 * berkas (foto hanya `{id, url}` dengan url relatif ke penyaji foto).
 */
final class PortalWorkItemPayload
{
    /**
     * @return array<string, mixed>|null null bila aset bukan milik baris PO kunjungan ini
     */
    public static function for(PortalVisit $visit, string $code): ?array
    {
        $row = PortalAssetLookup::row($visit, $code);

        if ($row === null) {
            return null;
        }

        $asset = $row->asset;
        $item = VendorWorkItem::query()->where('purchase_order_item_id', $row->id)->first();
        $photos = $item === null
            ? collect()
            : VendorWorkPhoto::query()->where('vendor_work_item_id', $item->id)->orderBy('id')->get(['id', 'kind']);

        $before = $photos->where('kind', VendorWorkPhotoKind::Before)->values();
        $after = $photos->where('kind', VendorWorkPhotoKind::After)->values();
        $finishReason = VendorWorkRecorder::finishBlockingReason($item, $before->count(), $after->count());
        // Petunjuk Usulkan Status (6.9b-2, M5): fungsi murni yang sama dengan penulis dan H05; slot lewat satu sumber scope (K18).
        $proposeReason = VendorWorkRecorder::proposeBlockingReason(
            $item,
            $visit->session->id,
            VendorStatusProposal::query()->pendingForAsset((string) $asset->id)->exists(),
            $item === null ? 0 : VendorStatusProposal::query()->forWorkItem($item->id)->count(),
        );

        $url = fn (VendorWorkPhoto $photo): array => [
            'id' => $photo->id,
            'url' => route('portal.work.photo.show', ['assetNumber' => $asset->asset_number, 'photo' => $photo->id], absolute: false),
        ];

        return [
            'asset_number' => $asset->asset_number,
            'name' => $asset->item->name,
            'brand' => $asset->brand,
            'model' => $asset->model_type,
            'room' => "{$asset->location->room_number} · {$asset->location->name}",
            'state' => VendorWorkState::of($item)->value,
            'started_at' => $item?->started_at->toIso8601String(),
            'finished_at' => $item?->finished_at?->toIso8601String(),
            'work_note' => $item?->work_note,
            'is_unrepairable' => $item !== null && (bool) $item->is_unrepairable,
            'urgent_note' => $item?->urgent_note,
            'can' => [
                'start' => VendorWorkRecorder::startBlockingReason($item) === null,
                'upload_before' => VendorWorkRecorder::uploadBlockingReason($item, $before->count()) === null,
                'upload_after' => VendorWorkRecorder::uploadBlockingReason($item, $after->count()) === null,
                'finish' => $finishReason === null,
                'propose' => $proposeReason === null,
            ],
            'finish_blocked_reason' => $finishReason,
            'propose_blocked_reason' => $proposeReason,
            'photos' => [
                'before' => $before->map($url)->all(),
                'after' => $after->map($url)->all(),
            ],
            'limits' => [
                'max_per_kind' => (int) config('inventory.vendor_photo.max_per_kind'),
                'min_per_kind_to_finish' => (int) config('inventory.vendor_photo.min_per_kind_to_finish'),
                'max_kb' => (int) config('inventory.vendor_photo.max_kb'),
            ],
        ];
    }
}
