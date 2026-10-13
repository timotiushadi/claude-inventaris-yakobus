<?php

namespace App\Http\Requests\Assets;

use App\Support\Tenancy\TenantContext;
use App\Support\Transfers\InterTenantGrantor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Isian Hibah Antar Tenant (SCR-F08, checkpoint 5.6a): hanya tenant tujuan. Wewenang diputuskan
 * middleware `can:grant,asset`. Sengaja hanya bentuk isian: tenant tujuan yang nonaktif/terhapus
 * dan seluruh larangan lain ditegakkan {@see InterTenantGrantor} terhadap baris terkunci
 * (422 pada `to_tenant_id` atau `asset`), jadi tidak ada aturan `active` yang bisa basi di sini.
 * Pesan khusus request ini dari `validation.custom.inter_tenant_grant_form`.
 */
class StoreGrantRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('to_tenant_id'))) {
            $this->merge(['to_tenant_id' => strtolower(trim($this->input('to_tenant_id')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'to_tenant_id' => [
                'required', 'string', 'uuid',
                Rule::exists('tenants', 'id')->whereNull('deleted_at'),
                Rule::notIn([app(TenantContext::class)->idOrNull()]),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'to_tenant_id.required' => __('validation.custom.inter_tenant_grant_form.to_tenant_required'),
            'to_tenant_id.uuid' => __('validation.custom.inter_tenant_grant_form.to_tenant_invalid'),
            'to_tenant_id.exists' => __('validation.custom.inter_tenant_grant_form.to_tenant_invalid'),
            'to_tenant_id.not_in' => __('validation.custom.inter_tenant_grant.same_tenant'),
        ];
    }
}
