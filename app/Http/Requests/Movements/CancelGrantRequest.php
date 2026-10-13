<?php

namespace App\Http\Requests\Movements;

use App\Exceptions\InterTenantGrantException;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Alasan batal hibah (SCR-F12, checkpoint 5.6a, G-171 butir 4): teks bebas, dipangkas, wajib,
 * maksimal {@see InterTenantGrantException::CANCEL_REASON_MAX} karakter. Wewenang diputuskan
 * middleware `can:cancelGrant,grant`; "hanya selama Diajukan" ditegakkan `InterTenantGrantor` (409).
 * Kolom pembawa galat bernama `cancel_reason` (sama dengan galat Grantor), bukan `reason`.
 */
class CancelGrantRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('cancel_reason'))) {
            $this->merge(['cancel_reason' => trim($this->input('cancel_reason'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'cancel_reason' => ['required', 'string', 'max:'.InterTenantGrantException::CANCEL_REASON_MAX],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cancel_reason.required' => __('validation.custom.inter_tenant_grant.cancel_reason_required'),
            'cancel_reason.string' => __('validation.custom.inter_tenant_grant.cancel_reason_required'),
            'cancel_reason.max' => __('validation.custom.inter_tenant_grant.cancel_reason_too_long'),
        ];
    }
}
