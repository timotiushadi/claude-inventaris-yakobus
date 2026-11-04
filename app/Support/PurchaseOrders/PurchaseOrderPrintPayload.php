<?php

namespace App\Support\PurchaseOrders;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderStatusEvent;
use App\Support\Tenancy\TenantContext;

/**
 * Payload lembar cetak PO (SCR-G07, checkpoint 6.6b, Q2 default arsitek): daftar putih literal, TANPA `bank_account`
 * Mitra, jalur berkas, pelaku, tenant PO, maupun id aset; baris diurutkan nomor aset (sama dengan Detail, DA-6). Ruangan
 * dibaca SAAT CETAK. Nilai uang lewat {@see PurchaseOrderRules::sumTotals()} (string, tanpa float). Syarat relasi:
 * `mitra`, `items.asset.item`, `items.asset.location`.
 *
 * REVISI ISI (Q-A, keputusan pemilik): `revision` naik pada setiap penulisan Draft DAN setiap transisi status
 * (`PurchaseOrderWriter`, `PurchaseOrderLifecycle`); yang dicetak di kertas adalah revisi ISI, yaitu `revision`
 * dikurangi jumlah event transisi (`from_status` tidak null), supaya PO Terbit yang dicetak ulang bernomor sama dengan
 * kertas bertanda tangan. {@see self::contentRevision()} adalah SATU-SATUNYA penghitungnya. Bergantung pada invarian
 * "satu transisi = +1 revisi dan tepat satu event bertujuan status baru" yang dijaga `PurchaseOrderLifecycle::transitionLocked()`
 * (revisi dan event ditulis dalam satu transaksi); event pertama (`from_status` null, Draft dibuat) tidak dihitung.
 */
class PurchaseOrderPrintPayload
{
    public function __construct(protected TenantContext $tenants) {}

    /**
     * @return array<string, mixed> kunci: `id`, `sheet`
     */
    public function for(PurchaseOrder $order): array
    {
        $items = $order->items
            ->sortBy(fn (PurchaseOrderItem $item): string => $item->asset->asset_number, SORT_STRING)
            ->map(fn (PurchaseOrderItem $item): array => [
                'asset_number' => $item->asset->asset_number,
                'name' => $item->asset->item->name,
                'room' => "{$item->asset->location->room_number} · {$item->asset->location->name}",
                'note' => $item->note,
                'unit_price' => $item->unit_price,
                'quantity' => $item->quantity,
                'total_price' => $item->total_price,
            ])
            ->values()->all();

        return [
            'id' => $order->id,
            'sheet' => [
                'tenant_name' => $this->tenants->tenant()->name,
                'po_number' => $order->po_number,
                'po_type' => $order->po_type->value,
                'status' => $order->status->value,
                'revision' => $this->contentRevision($order),
                'created_at' => $order->created_at?->toIso8601String(),
                'mitra' => [
                    'name' => $order->mitra->name,
                    'address' => $order->mitra->address,
                    'contact_pic' => $order->mitra->contact_pic,
                ],
                'problem_description' => $order->problem_description,
                'note' => $order->note,
                'items' => $items,
                'total_value' => PurchaseOrderRules::sumTotals($order->items->pluck('total_price')->all()),
            ],
        ];
    }

    /**
     * Revisi isi yang dicetak (Q-A): `revision` dikurangi jumlah event transisi status. Satu kueri hitung.
     */
    public function contentRevision(PurchaseOrder $order): int
    {
        $transitions = PurchaseOrderStatusEvent::query()
            ->where('purchase_order_id', $order->id)
            ->whereNotNull('from_status')
            ->count();

        return $order->revision - $transitions;
    }
}
