<?php

namespace App\Http\Requests\MasterData;

use App\Models\Donor;
use App\Rules\NoExactDuplicateName;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Tambah/ubah Donatur (SCR-L10, BR-151, FR-11). Nama wajib; telepon dan
 * alamat boleh kosong (donasi anonim lazim). Nama yang persis sama ditolak
 * (pola 3.4-D); wewenang kelola diperiksa middleware rute
 * (`master.donor.manage`, tanpa batasan tenant -- beda dari Mitra/BR-152).
 */
class SaveDonorRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $tidied = [];

        foreach (['name', 'phone', 'address'] as $field) {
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
        $current = $this->route('donor');

        return [
            'name' => [
                'required', 'string', 'max:150',
                new NoExactDuplicateName(Donor::class, $current instanceof Donor ? $current->id : null, 'validation.custom.donor_name.duplicate'),
            ],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
