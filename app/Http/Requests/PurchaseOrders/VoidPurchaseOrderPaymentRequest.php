<?php

namespace App\Http\Requests\PurchaseOrders;

use App\Policies\PurchaseOrderPolicy;
use App\Support\PurchaseOrders\Payments\PurchaseOrderPaymentRecorder;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Isian Batalkan Pembayaran PO (`POST purchase-orders/{purchaseOrder}/payments/{payment}/void`, checkpoint 6.11c): HANYA
 * `expected_entry_count` yang dibekukan dialog. Alasan pembatalan TIDAK divalidasi di sini (satu sumber di
 * {@see PurchaseOrderPaymentRecorder::normalizeVoidReason()}). Wewenang lewat `can:recordPayment` ({@see PurchaseOrderPolicy}).
 */
class VoidPurchaseOrderPaymentRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'expected_entry_count' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $count = __('ui.purchase_order_payment.errors.entry_count_required');

        return [
            'expected_entry_count.required' => $count,
            'expected_entry_count.integer' => $count,
            'expected_entry_count.min' => $count,
        ];
    }
}
