<?php

namespace App\Http\Requests\MasterData;

use App\Models\Location;
use App\Rules\MainLocationCodeIsValid;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Tambah/ubah Lokasi Utama (SCR-L15, FR-03, BR-162). Wewenang diperiksa
 * middleware rute (`can:master.other.manage`).
 */
class SaveMainLocationRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $tidied = [];

        foreach (['name'] as $field) {
            if (is_string($this->input($field))) {
                $tidied[$field] = trim((string) preg_replace('/\s+/u', ' ', $this->input($field)));
            }
        }

        if (is_string($this->input('code'))) {
            $tidied['code'] = trim($this->input('code'));
        }

        $this->merge($tidied);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $current = $this->route('main_location');
        $ignoreId = $current instanceof Location ? $current->id : null;

        return [
            'code' => ['required', 'string', new MainLocationCodeIsValid($ignoreId)],
            'name' => ['required', 'string', 'max:64'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
