<?php

namespace App\Http\Requests\PurchaseOrders;

use App\Policies\PurchaseOrderPolicy;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Isian Terbitkan PO (`POST purchase-orders/{purchaseOrder}/issue`, checkpoint 6.6a, ST-P5): berkas scan ber-TTD
 * (`signed_scan`, multipart) dan `expected_revision` yang dibekukan dialog saat dibuka (Q3, G-70 butir 3). Wewenang
 * diputuskan middleware `can:issue` ({@see PurchaseOrderPolicy}); status, kondisi aset, dan Mitra ditegakkan
 * {@see PurchaseOrderLifecycle} terhadap baris terkunci. Pesan khusus dipasang per request, bukan di blok `custom` global.
 */
class IssuePurchaseOrderRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'signed_scan' => ['required', ...PurchaseOrderFiles::signedUploadRules()],
            'expected_revision' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $form = 'validation.custom.purchase_order_form.';
        $type = __($form.'signed_scan_type');
        $size = __($form.'signed_scan_size', ['max' => max(1, intdiv((int) config('inventory.purchase_order_signed.max_kb'), 1024))]);

        return [
            'signed_scan.required' => __($form.'signed_scan_required'),
            'signed_scan.file' => $type,
            'signed_scan.mimes' => $type,
            'signed_scan.max' => $size,
            'signed_scan.uploaded' => $size,
            'expected_revision.required' => __($form.'expected_revision_required'),
            'expected_revision.integer' => __($form.'expected_revision_required'),
            'expected_revision.min' => __($form.'expected_revision_required'),
        ];
    }
}
