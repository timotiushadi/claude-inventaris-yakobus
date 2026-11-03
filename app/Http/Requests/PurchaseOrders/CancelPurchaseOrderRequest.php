<?php

namespace App\Http\Requests\PurchaseOrders;

use App\Exceptions\PurchaseOrderException;
use App\Policies\PurchaseOrderPolicy;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Isian Batalkan PO (`POST purchase-orders/{purchaseOrder}/cancellation`, checkpoint 6.6a, Q5): `reason` wajib dan
 * paling banyak {@see PurchaseOrderException::CANCEL_REASON_MAX} karakter, `expected_revision` dari dialog. Wewenang
 * lewat `can:cancel` ({@see PurchaseOrderPolicy}). Alasan kosong sesudah `trim` dan terlalu panjang (hitung
 * karakter, bukan byte) diulang {@see PurchaseOrderLifecycle::cancel()} sebagai pertahanan kedua.
 */
class CancelPurchaseOrderRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $this->merge(['reason' => trim($this->input('reason'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'max:'.PurchaseOrderException::CANCEL_REASON_MAX],
            'expected_revision' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $form = 'validation.custom.purchase_order_form.';
        $required = __($form.'cancel_reason_required');

        return [
            'reason.required' => $required,
            'reason.string' => $required,
            'reason.max' => __($form.'cancel_reason_too_long', ['max' => PurchaseOrderException::CANCEL_REASON_MAX]),
            'expected_revision.required' => __($form.'expected_revision_required'),
            'expected_revision.integer' => __($form.'expected_revision_required'),
            'expected_revision.min' => __($form.'expected_revision_required'),
        ];
    }
}
