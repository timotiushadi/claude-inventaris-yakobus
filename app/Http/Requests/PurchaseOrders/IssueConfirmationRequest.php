<?php

namespace App\Http\Requests\PurchaseOrders;

use App\Exceptions\PurchaseOrderException;
use App\Policies\PurchaseOrderPolicy;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Isian Terbitkan Draft Konfirmasi (`POST purchase-orders/{purchaseOrder}/confirmation`, checkpoint 6.11a, Q-G2 = A): nama
 * petugas M&E (`me_name`, wajib, paling banyak {@see PurchaseOrderException::ME_NAME_MAX} karakter) dan `expected_revision`.
 * Wewenang lewat `can:issueConfirmation` ({@see PurchaseOrderPolicy}). Nama kosong sesudah `trim` dan terlalu panjang
 * (hitung karakter, bukan byte) diulang {@see PurchaseOrderLifecycle::issueConfirmation()} sebagai pertahanan kedua.
 */
class IssueConfirmationRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('me_name'))) {
            $this->merge(['me_name' => trim($this->input('me_name'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'me_name' => ['required', 'string', 'max:'.PurchaseOrderException::ME_NAME_MAX],
            'expected_revision' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $form = 'validation.custom.purchase_order_form.';
        $required = __($form.'me_name_required');
        $revision = __($form.'expected_revision_required');

        return [
            'me_name.required' => $required,
            'me_name.string' => $required,
            'me_name.max' => __($form.'me_name_too_long', ['max' => PurchaseOrderException::ME_NAME_MAX]),
            'expected_revision.required' => $revision,
            'expected_revision.integer' => $revision,
            'expected_revision.min' => $revision,
        ];
    }
}
