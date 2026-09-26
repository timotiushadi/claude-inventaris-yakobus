<?php

namespace App\Http\Requests\Assets;

use App\Support\Assets\AssetDraftRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Simpan sebagai Draft dari wizard Catat Aset (SCR-C04), checkpoint 4.2a.
 * Hanya bentuk isian yang diperiksa; kelengkapan diperiksa saat finalisasi
 * ({@see AssetDraftRules::finalize()}). `intent=finalize` berarti petugas
 * menekan Finalkan di langkah Tinjau: draft disimpan dulu, lalu diteruskan ke
 * SCR-C09.
 */
class SaveAssetDraftRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $tidied = [];

        foreach (['name_note', 'brand', 'model_type', 'serial_number', 'invoice_number'] as $field) {
            if (is_string($this->input($field))) {
                $value = trim((string) preg_replace('/\s+/u', ' ', $this->input($field)));
                $tidied[$field] = $value === '' ? null : $value;
            }
        }

        $this->merge($tidied);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...app(AssetDraftRules::class)->draft(),
            'intent' => ['nullable', 'in:draft,finalize'],
        ];
    }

    public function wantsToFinalize(): bool
    {
        return $this->input('intent') === 'finalize';
    }
}
