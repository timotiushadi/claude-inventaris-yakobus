<?php

namespace App\Support\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use App\Support\Authorization\AbilityResolver;

/**
 * Payload Detail PO (SCR-G06), checkpoint 6.5b: daftar putih literal. TANPA `offer_path` (hanya `has_offer`,
 * unduh = 6.6), tenant, atau pelaku. Baris diurutkan nomor aset di PHP (DA-6). Nilai lewat
 * {@see PurchaseOrderRules::sumTotals()}. Syarat relasi (satu muatan, tanpa N+1): `mitra`,
 * `items.asset.item`, `items.asset.location`.
 *
 * `can.update_draft` = berwenang (Policy `updateDraft`) DAN status Draft; bagi yang berwenang pada PO bukan Draft,
 * `update_draft_blocked_reason` berisi teks `not_draft` (tombol nonaktif beralasan). Tab Pembayaran hanya bagi
 * pemegang `po.payment.view` (DA-2).
 */
class PurchaseOrderDetailPayload
{
    public function __construct(protected AbilityResolver $abilities) {}

    /**
     * @return array<string, mixed> kunci: `purchase_order`, `items`, `tabs`, `can` {update_draft, view_asset}, `update_draft_blocked_reason`
     */
    public function for(User $user, PurchaseOrder $order): array
    {
        $isDraft = $order->status === PurchaseOrderStatus::Draft;
        $entitled = $user->can('updateDraft', $order);
        $items = $order->items
            ->sortBy(fn (PurchaseOrderItem $item): string => $item->asset->asset_number, SORT_STRING)
            ->map(fn (PurchaseOrderItem $item): array => [
                'asset' => [
                    'id' => $item->asset->id,
                    'asset_number' => $item->asset->asset_number,
                    'name' => $item->asset->item->name,
                    'room' => "{$item->asset->location->room_number} · {$item->asset->location->name}",
                ],
                'unit_price' => $item->unit_price,
                'quantity' => $item->quantity,
                'total_price' => $item->total_price,
                'note' => $item->note,
            ])
            ->values()->all();

        return [
            'purchase_order' => [
                'id' => $order->id,
                'po_number' => $order->po_number,
                'po_type' => $order->po_type->value,
                'status' => $order->status->value,
                'revision' => $order->revision,
                'mitra' => ['name' => $order->mitra->name],
                'problem_description' => $order->problem_description,
                'note' => $order->note,
                'has_offer' => $order->offer_path !== null,
                'total_value' => PurchaseOrderRules::sumTotals($order->items->pluck('total_price')->all()),
                'created_at' => $order->created_at?->toIso8601String(),
            ],
            'items' => $items,
            // Lima tab (DA-2); Pembayaran hanya bagi `po.payment.view`. Isi tab selain Daftar Aset = placeholder.
            'tabs' => [
                'assets',
                'work_sessions',
                'status_proposals',
                'documents',
                ...($this->abilities->has($user, 'po.payment.view') ? ['payments'] : []),
            ],
            'can' => [
                'update_draft' => $entitled && $isDraft,
                'view_asset' => $this->abilities->has($user, 'asset.view'),
            ],
            'update_draft_blocked_reason' => $entitled && ! $isDraft ? __('ui.purchase_order.flash.not_draft') : null,
        ];
    }
}
