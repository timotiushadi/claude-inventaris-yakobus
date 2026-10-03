<?php

namespace App\Http\Requests\Assets;

use App\Enums\ChildItemType;
use App\Models\AssetChildItem;
use App\Support\Assets\ChildItems\ChildItemEditor;
use App\Support\Assets\ChildItems\ChildItemRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Isian Ubah Item Anak. Tipe A (4.5a): nama, aktif/nonaktif, dan definisi
 * interval. Tipe B (4.5b): nama, jumlah, dan satuan; status berubah lewat
 * jalurnya sendiri. Aturan mengikuti tipe baris tersimpan (route binding),
 * bukan kiriman klien, dan isian milik tipe lain ditolak. Isian yang tidak
 * dikirim berarti tidak diubah. `type` dan `asset_id` tidak punya aturan,
 * jadi tidak pernah masuk `validated()` walau terkirim (BR-66). Aturan
 * domain ada di {@see ChildItemEditor}.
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
        /** @var AssetChildItem $item */
        $item = $this->route('childItem');

        return $item->type === ChildItemType::B
            ? ChildItemRules::component(creating: false)
            : [...ChildItemRules::definition(creating: false), ...ChildItemRules::componentFieldsProhibited()];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ChildItemRules::prohibitedMessages();
    }

    /**
     * Pada komponen Tipe B `quantity` adalah "Jumlah" (atribut global "Jumlah unit" milik wizard aset).
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['quantity' => 'Jumlah'];
    }
}
