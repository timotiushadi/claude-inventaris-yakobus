<?php

namespace App\Support\PurchaseOrders;

use App\Models\PurchaseOrder;

/**
 * SATU bentuk baris Daftar PO (SCR-G03), checkpoint 6.5b: daftar putih literal. Sengaja TANPA `tenant_id`,
 * `offer_path`, `revision`, `created_by`, `problem_description`, dan `note`. Nilai = jumlah `total_price` baris
 * lewat {@see PurchaseOrderRules::sumTotals()} (aturan uang: string, tidak pernah float). Syarat relasi dari
 * {@see PurchaseOrderListQuery::paginate()}: `mitra`, `items` (kolom terpilih), dan `items_count`. Perihal
 * (`subject`, 6.6c) ikut sebagai teks sekunder di bawah nomor (null untuk PO lama).
 */
class PurchaseOrderRowPayload
{
    /**
     * @return array{id: string, po_number: string, po_type: string, status: string, mitra_name: string, subject: string|null, asset_count: int, total_value: string, number_year: int}
     */
    public function row(PurchaseOrder $order): array
    {
        return [
            'id' => $order->id,
            'po_number' => $order->po_number,
            'po_type' => $order->po_type->value,
            'status' => $order->status->value,
            'mitra_name' => $order->mitra->name,
            'subject' => $order->subject,
            'asset_count' => (int) $order->items_count,
            'total_value' => PurchaseOrderRules::sumTotals($order->items->pluck('total_price')->all()),
            'number_year' => $order->number_year,
        ];
    }
}
