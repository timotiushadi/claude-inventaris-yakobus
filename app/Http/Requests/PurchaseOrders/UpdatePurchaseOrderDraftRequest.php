<?php

namespace App\Http\Requests\PurchaseOrders;

use App\Enums\PurchaseOrderType;
use App\Models\PurchaseOrder;
use App\Support\PurchaseOrders\PurchaseOrderRules;

/**
 * Isian Ubah Draft PO (`PUT purchase-orders/{purchaseOrder}`, checkpoint 6.5a). Jenis tidak dapat diubah (`po_type`
 * dilarang); jenis diambil dari PO yang dibind. `expected_revision` wajib (G-70 butir 3). Insidental: deskripsi masalah
 * wajib, berkas penawaran opsional (bila kosong, berkas tersimpan dipertahankan); Rutin tidak memakai berkas.
 */
class UpdatePurchaseOrderDraftRequest extends SavePurchaseOrderDraftRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $order = $this->route('purchaseOrder');
        $insidental = $order instanceof PurchaseOrder && $order->po_type === PurchaseOrderType::Insidental;

        return [
            'po_type' => ['prohibited'],
            'expected_revision' => ['required', 'integer', 'min:1'],
            'problem_description' => [$insidental ? 'required' : 'nullable', 'string', 'max:'.PurchaseOrderRules::PROBLEM_MAX],
            'offer' => $this->offerRules($insidental, required: false),
            ...$this->sharedRules(),
        ];
    }
}
