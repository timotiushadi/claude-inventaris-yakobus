<?php

namespace App\Http\Requests\MasterData;

use App\Models\WorkType;
use App\Rules\NoExactDuplicateName;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Tambah/ubah Jenis Pekerjaan (SCR-L16). Nama yang persis sama di tenant aktif ditolak (6.2b); wewenang diperiksa middleware rute.
 */
class SaveWorkTypeRequest extends FormRequest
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
        $current = $this->route('workType');

        return [
            'name' => [
                'required', 'string', 'max:100',
                new NoExactDuplicateName(WorkType::class, $current instanceof WorkType ? $current->id : null, 'validation.custom.work_type_name.duplicate'),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
