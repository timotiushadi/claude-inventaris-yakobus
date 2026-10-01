<?php

namespace App\Http\Requests\Assets;

use App\Models\Asset;
use App\Policies\AssetPolicy;
use App\Support\Assets\AssetEditRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Isian Edit Aset (SCR-C11), checkpoint 4.4b. Wewenang diputuskan middleware
 * `can:update,asset` ({@see AssetPolicy::update()}); aturan per
 * field ada di {@see AssetEditRules} ("sama dengan tersimpan = lolos; baru =
 * aturan penuh"). Field yang tidak punya aturan -- nomor aset, Kategori,
 * Ruangan, status, nilai, nilai buku -- tidak masuk `validated()`, jadi
 * diabaikan bila terkirim.
 */
class UpdateAssetRequest extends FormRequest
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

        if (is_array($this->input('custom_fields'))) {
            $tidied['custom_fields'] = array_map(
                fn (mixed $value): mixed => is_string($value) && trim($value) === '' ? null : (is_string($value) ? trim($value) : $value),
                $this->input('custom_fields'),
            );
        }

        $this->merge($tidied);
    }

    /**
     * Isian yang tidak dikirim diisi dari nilai tersimpan: "tidak dikirim"
     * berarti "tidak diubah".
     *
     * @return array<string, mixed>
     */
    public function validationData(): array
    {
        return app(AssetEditRules::class)->complete($this->editedAsset(), parent::validationData());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return app(AssetEditRules::class)->rules($this->editedAsset(), $this->validationData());
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return app(AssetEditRules::class)->messages();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return app(AssetEditRules::class)->attributes($this->editedAsset());
    }

    protected function editedAsset(): Asset
    {
        /** @var Asset $asset */
        $asset = $this->route('asset');

        return $asset->loadMissing(['item.category.parent', 'customFieldValues']);
    }
}
