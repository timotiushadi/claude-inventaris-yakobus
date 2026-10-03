<?php

namespace App\Http\Requests\Assets;

use App\Support\Assets\ChildItems\ChildItemEditor;
use App\Support\Assets\ChildItems\ChildItemRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Isian Tambah Item Anak Tipe A (checkpoint 4.5a). Wewenang diputuskan
 * middleware `can:manageChildItems,asset`; aturan domain ditegakkan
 * {@see ChildItemEditor}. Tipe B ditolak jelas (4.5b).
 */
class StoreChildItemRequest extends FormRequest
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
        return [...ChildItemRules::typeA(), ...ChildItemRules::definition(creating: true)];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['type.in' => __('validation.custom.child_item.type_unsupported')];
    }
}
