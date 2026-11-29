<?php

namespace App\Http\Requests\PurchaseOrders;

use App\Exceptions\PurchaseOrderException;
use App\Policies\PurchaseOrderPolicy;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\PurchaseOrders\PurchaseOrderLifecycle;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Isian Tutup PO dengan scan Draft Konfirmasi ber-TTD (`POST purchase-orders/{purchaseOrder}/confirmation/scan`, checkpoint
 * 6.11a, Q-G3 = A): berkas (`confirmation_scan`, multipart; ekstensi dan ukuran = `inventory.purchase_order_signed.*`) dan
 * `expected_revision` yang dibekukan dialog. Wewenang lewat `can:uploadConfirmation` ({@see PurchaseOrderPolicy}); status dan
 * penerbitan Draft Konfirmasi ditegakkan {@see PurchaseOrderLifecycle} terhadap baris terkunci.
 *
 * 6.11e: `update_schedules` (kotak "Perbarui jadwal aset PO ini"). Peta `expected_schedules` (id aset => tenggat yang dibekukan
 * dialog) SENGAJA tidak punya aturan di sini: bentuknya diperiksa controller dan {@see PurchaseOrderLifecycle} supaya semua
 * galatnya ada di satu kunci `schedules`.
 */
class CloseWithConfirmationRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'confirmation_scan' => ['required', ...PurchaseOrderFiles::signedUploadRules()],
            'expected_revision' => ['required', 'integer', 'min:1'],
            'update_schedules' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $form = 'validation.custom.purchase_order_form.';
        $type = __($form.'confirmation_scan_type');
        $size = __($form.'confirmation_scan_size', ['max' => max(1, intdiv((int) config('inventory.purchase_order_signed.max_kb'), 1024))]);
        $revision = __($form.'expected_revision_required');

        return [
            'confirmation_scan.required' => __($form.'confirmation_scan_required'),
            'confirmation_scan.file' => $type,
            'confirmation_scan.mimes' => $type,
            'confirmation_scan.max' => $size,
            'confirmation_scan.uploaded' => $size,
            'expected_revision.required' => $revision,
            'expected_revision.integer' => $revision,
            'expected_revision.min' => $revision,
            'update_schedules.boolean' => PurchaseOrderException::messageFor(PurchaseOrderException::REASON_SCHEDULES_INVALID),
        ];
    }
}
