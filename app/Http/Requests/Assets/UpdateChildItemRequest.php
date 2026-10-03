<?php

namespace App\Http\Requests\Assets;

use App\Support\Assets\ChildItems\ChildItemEditor;
use App\Support\Assets\ChildItems\ChildItemRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Isian Ubah Item Anak Tipe A (checkpoint 4.5a): nama, aktif/nonaktif, dan
 * definisi interval. Isian yang tidak dikirim berarti tidak diubah. `type` dan
 * `asset_id` tidak punya aturan, jadi tidak pernah masuk `validated()` walau
 * terkirim (BR-66). Aturan domain ada di {@see ChildItemEditor}.
 */
class UpdateChildItemRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ChildItemRules::definition(creating: false);
    }
}
