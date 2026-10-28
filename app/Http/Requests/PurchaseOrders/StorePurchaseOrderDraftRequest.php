<?php

namespace App\Http\Requests\PurchaseOrders;

use App\Enums\PurchaseOrderType;
use App\Support\PurchaseOrders\PurchaseOrderRules;
use Illuminate\Validation\Rule;

/**
 * Isian Buat Draft PO (`POST purchase-orders`, checkpoint 6.5a). Jenis wajib (Rutin | Insidental); Insidental wajib
 * punya deskripsi masalah dan satu berkas penawaran final `offer` (K-5 a); Rutin tidak memakai berkas.
 */
class StorePurchaseOrderDraftRequest extends SavePurchaseOrderDraftRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $insidental = $this->input('po_type') === PurchaseOrderType::Insidental->value;

        return [
            'po_type' => ['required', Rule::enum(PurchaseOrderType::class)],
            'problem_description' => [$insidental ? 'required' : 'nullable', 'string', 'max:'.PurchaseOrderRules::PROBLEM_MAX],
            'offer' => $this->offerRules($insidental, required: true),
            ...$this->sharedRules(),
        ];
    }
}
