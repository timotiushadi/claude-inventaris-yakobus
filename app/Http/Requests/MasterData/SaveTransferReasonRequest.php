<?php

namespace App\Http\Requests\MasterData;

use App\Models\TransferReason;
use App\Rules\NoExactDuplicateName;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Tambah/ubah Alasan Pemindahan (SCR-L08). Nama yang persis sama di tenant aktif ditolak (3.4-D); wewenang diperiksa middleware rute.
 */
class SaveTransferReasonRequest extends FormRequest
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
        $current = $this->route('transferReason');

        return [
            'name' => [
                'required', 'string', 'max:100',
                new NoExactDuplicateName(TransferReason::class, $current instanceof TransferReason ? $current->id : null, 'validation.custom.transfer_reason_name.duplicate'),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
