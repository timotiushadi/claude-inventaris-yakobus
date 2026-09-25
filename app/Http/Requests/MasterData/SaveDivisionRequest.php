<?php

namespace App\Http\Requests\MasterData;

use App\Models\Division;
use App\Rules\NoExactDuplicateName;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Tambah/ubah Divisi Pengelola (SCR-L14). Nama yang persis sama di tenant aktif ditolak (3.4-D); wewenang diperiksa middleware rute.
 */
class SaveDivisionRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $tidied = [];

        foreach (['name'] as $field) {
            if (is_string($this->input($field))) {
                $tidied[$field] = trim((string) preg_replace('/\s+/u', ' ', $this->input($field)));
            }
        }

        $this->merge($tidied);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $current = $this->route('division');

        return [
            'name' => [
                'required', 'string', 'max:100',
                new NoExactDuplicateName(Division::class, $current instanceof Division ? $current->id : null, 'validation.custom.division_name.duplicate'),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
