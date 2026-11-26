<?php

namespace App\Http\Requests\PurchaseOrders;

use App\Policies\PurchaseOrderPolicy;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Isian Nyatakan Selesai (`POST purchase-orders/{purchaseOrder}/completion`, checkpoint 6.11a, Q-G1 = A tombol cadangan):
 * hanya `expected_revision` yang dibekukan dialog saat dibuka. Wewenang lewat `can:complete` ({@see PurchaseOrderPolicy});
 * status, sesi terbuka, dan crosscheck ditegakkan {@see PurchaseOrderLifecycle} terhadap baris terkunci.
 */
class CompletePurchaseOrderRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'expected_revision' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $required = __('validation.custom.purchase_order_form.expected_revision_required');

        return [
            'expected_revision.required' => $required,
            'expected_revision.integer' => $required,
            'expected_revision.min' => $required,
        ];
    }
}
