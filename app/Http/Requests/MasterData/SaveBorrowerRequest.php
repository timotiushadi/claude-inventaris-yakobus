<?php

namespace App\Http\Requests\MasterData;

use App\Models\Borrower;
use App\Rules\InternalBorrowerTenant;
use App\Rules\NoExactDuplicateName;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Tambah/ubah Peminjam (SCR-L11). Seluruh isian wajib (BR-148). Nama yang persis sama di tenant aktif ditolak (3.4-D); wewenang kelola diperiksa middleware rute.
 */
class SaveBorrowerRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $tidied = [];

        foreach (['name', 'institution', 'phone', 'address'] as $field) {
            if (is_string($this->input($field))) {
                $tidied[$field] = trim((string) preg_replace('/\s+/u', ' ', $this->input($field)));
            }
        }

        // Ubah tanpa mengirim penanda Internal = penanda lama dipertahankan (form lama tidak
        // memuatnya). Dengan begitu aturan Internal tetap diperiksa, mis. mengaktifkan
        // kembali Peminjam Internal kedua untuk tenant sasaran yang sama.
        $current = $this->route('borrower');

        if ($current instanceof Borrower && ! $this->has('internal_tenant_id')) {
            $tidied['internal_tenant_id'] = $current->internal_tenant_id;
        }

        if ($this->input('internal_tenant_id') === '') {
            $tidied['internal_tenant_id'] = null;
        }

        $this->merge($tidied);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $current = $this->route('borrower');

        return [
            'name' => [
                'required', 'string', 'max:100',
                new NoExactDuplicateName(Borrower::class, $current instanceof Borrower ? $current->id : null, 'validation.custom.borrower_name.duplicate'),
            ],
            'institution' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:30'],
            'address' => ['required', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
            'internal_tenant_id' => [
                'sometimes', 'nullable', 'string',
                new InternalBorrowerTenant(
                    $current instanceof Borrower ? $current : null,
                    $this->has('is_active') ? $this->boolean('is_active') : ($current instanceof Borrower ? $current->is_active : true),
                ),
            ],
        ];
    }
}
