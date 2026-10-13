<?php

namespace App\Http\Requests\Movements;

use App\Support\Transfers\GrantDocumentFiles;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Unggah BA Hibah final (SCR-F12, checkpoint 5.6a, BR-154): nomor BA (diketik, dipangkas, maks 100)
 * dan berkas scan ber-TTD (pdf/jpg/jpeg/png; batas ukuran dari `config('inventory.grant_document.max_kb')`).
 * Wewenang diputuskan middleware `can:uploadGrantDocument,grant`; aturan bisnis (sekali unggah, hanya
 * selama Diajukan) ditegakkan `InterTenantGrantor` (409). Validasi gagal terjadi SEBELUM berkas
 * disimpan, jadi tidak ada berkas tersisa. Pesan khusus request ini dari
 * `validation.custom.inter_tenant_grant_form`.
 */
class UploadGrantDocumentRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('ba_number'))) {
            $this->merge(['ba_number' => trim($this->input('ba_number'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'ba_number' => ['required', 'string', 'max:100'],
            'document' => ['required', ...GrantDocumentFiles::uploadRules()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ba_number.required' => __('validation.custom.inter_tenant_grant.ba_number_required'),
            'ba_number.string' => __('validation.custom.inter_tenant_grant.ba_number_required'),
            'ba_number.max' => __('validation.custom.inter_tenant_grant_form.ba_number_max'),
            'document.required' => __('validation.custom.inter_tenant_grant.document_required'),
            'document.file' => __('validation.custom.inter_tenant_grant_form.document_invalid'),
            'document.mimes' => __('validation.custom.inter_tenant_grant_form.document_invalid'),
            'document.uploaded' => __('validation.custom.inter_tenant_grant_form.document_too_large'),
            'document.max' => __('validation.custom.inter_tenant_grant_form.document_too_large'),
        ];
    }
}
