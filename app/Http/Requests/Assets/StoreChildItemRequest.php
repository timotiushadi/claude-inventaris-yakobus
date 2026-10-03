<?php

namespace App\Http\Requests\Assets;

use App\Enums\ChildItemType;
use App\Support\Assets\ChildItems\ChildItemEditor;
use App\Support\Assets\ChildItems\ChildItemRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Isian Tambah Item Anak: Tipe A (kewajiban berjadwal, 4.5a) atau Tipe B
 * (komponen fisik, 4.5b), dipilih `type` (bawaan A). Wewenang diputuskan
 * middleware `can:manageChildItems,asset`; aturan domain ditegakkan
 * {@see ChildItemEditor}. Isian milik tipe lain ditolak, bukan diabaikan.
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
        $type = ChildItemRules::typeOf($this->input('type'));

        return [
            ...ChildItemRules::type(),
            ...($type === ChildItemType::B
                ? ChildItemRules::component(creating: true)
                : [...ChildItemRules::definition(creating: true), ...ChildItemRules::componentFieldsProhibited()]),
        ];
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
