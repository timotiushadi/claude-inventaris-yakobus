<?php

namespace App\Http\Requests\PurchaseOrders;

use App\Policies\PurchaseOrderPolicy;
use App\Support\PurchaseOrders\Payments\PurchaseOrderPaymentRecorder;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Isian Catat Pembayaran PO (`POST purchase-orders/{purchaseOrder}/payments`, checkpoint 6.11c, FR-13): HANYA bentuk berkas
 * (`invoice`, multipart, opsional; ekstensi dan ukuran = `inventory.purchase_order_signed.*`, DA-6.11c-5) dan `expected_entry_count`
 * yang dibekukan dialog. Aturan nominal, tanggal bayar, dan catatan TIDAK divalidasi di sini: satu sumber di
 * {@see PurchaseOrderPaymentRecorder}/`PurchaseOrderRules`. Wewenang lewat `can:recordPayment` ({@see PurchaseOrderPolicy}).
 */
class RecordPurchaseOrderPaymentRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'invoice' => ['nullable', ...PurchaseOrderFiles::invoiceUploadRules()],
            'expected_entry_count' => ['required', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $type = __('ui.purchase_order_payment.errors.invoice_type');
        $size = __('ui.purchase_order_payment.errors.invoice_size');
        $count = __('ui.purchase_order_payment.errors.entry_count_required');

        return [
            'invoice.file' => $type,
            'invoice.mimes' => $type,
            'invoice.max' => $size,
            'invoice.uploaded' => $size,
            'expected_entry_count.required' => $count,
            'expected_entry_count.integer' => $count,
            'expected_entry_count.min' => $count,
        ];
    }
}
