<?php

namespace App\Http\Requests\PurchaseOrders;

use App\Policies\PurchaseOrderPolicy;
use App\Support\Assets\FiscalCalendar;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Isian Buka Sesi Kerja Vendor (`POST purchase-orders/{purchaseOrder}/work-sessions`, checkpoint 6.7a, ADR-0013):
 * `spk_number` wajib (dipangkas, paling banyak 100 karakter) dan `session_date` opsional `Y-m-d` yang sah antara 2000-01-01
 * dan 2099-12-31 (2026-02-30 ditolak). Kolom lain (`token`, `tenant_id`, `purchase_order_id`, ...) DIABAIKAN: hanya
 * `validated()` yang dipakai pengontrol, dan PO datang dari rute. Wewenang lewat `can:openWorkSession`
 * ({@see PurchaseOrderPolicy}).
 */
class OpenWorkSessionRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('spk_number'))) {
            $this->merge(['spk_number' => trim($this->input('spk_number'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'spk_number' => ['required', 'string', 'max:100'],
            'session_date' => ['nullable', 'bail', 'string', 'date_format:Y-m-d', function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || FiscalCalendar::parseStrictDate($value) === null || ! FiscalCalendar::isWithinSupportedRange($value)) {
                    $fail(__('validation.date_format', ['attribute' => __('validation.attributes.session_date')]));
                }
            }],
        ];
    }
}
