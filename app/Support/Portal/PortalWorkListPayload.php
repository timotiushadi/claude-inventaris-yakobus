<?php

namespace App\Support\Portal;

use App\Enums\VendorWorkState;
use App\Models\PurchaseOrderItem;
use App\Models\VendorWorkItem;

/**
 * Payload SCR-H02 (daftar aset PO untuk vendor; checkpoint 6.8b, ADR-0013 butir 14): daftar putih berupa larik literal,
 * jumlah kueri tetap (baris PO + aset + jenis barang + ruangan, lalu baris kerja) berapa pun jumlah barisnya. TANPA id PO, aset,
 * baris, atau tenant, nama tenant, harga, catatan baris PO, `problem_description`, SPK, pelaku, dan sidik. Satu-satunya pembangun
 * prop halaman `portal/work-list`.
 */
final class PortalWorkListPayload
{
    /**
     * @return array{po_number: string, subject: string|null, counts: array{total: int, not_started: int, in_progress: int, finished: int}, items: list<array{asset_number: string, name: string, brand: string|null, model: string|null, room: string, state: string, is_unrepairable: bool}>}
     */
    public static function for(PortalVisit $visit): array
    {
        $rows = PurchaseOrderItem::query()
            ->where('purchase_order_id', $visit->order->id)
            ->with(['asset.item:id,name', 'asset.location'])
            ->get();

        /** @var array<string, VendorWorkItem> $work */
        $work = VendorWorkItem::query()->where('purchase_order_id', $visit->order->id)->get()->keyBy('purchase_order_item_id')->all();

        $items = [];
        $counts = ['total' => 0, 'not_started' => 0, 'in_progress' => 0, 'finished' => 0];

        foreach ($rows as $row) {
            $asset = $row->asset;
            $item = $work[$row->id] ?? null;
            $state = VendorWorkState::of($item);

            $counts['total']++;
            $counts[$state->value]++;

            $items[] = [
                'asset_number' => $asset->asset_number,
                'name' => $asset->item->name,
                'brand' => $asset->brand,
                'model' => $asset->model_type,
                'room' => "{$asset->location->room_number} · {$asset->location->name}",
                'state' => $state->value,
                'is_unrepairable' => $item !== null && $item->finished_at !== null && (bool) $item->is_unrepairable,
            ];
        }

        usort($items, fn (array $a, array $b): int => strcmp($a['asset_number'], $b['asset_number']));

        return [
            'po_number' => $visit->order->po_number,
            'subject' => $visit->order->subject,
            'counts' => $counts,
            'items' => $items,
        ];
    }
}
