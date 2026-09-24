<?php

namespace App\Http\Requests\MasterData;

use App\Models\MasterUnit;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Tambah/ubah Satuan Hitung (SCR-L06). Nama unik di antara satuan yang belum
 * dibuang; `is_active` hanya berarti saat mengubah.
 */
class SaveUnitRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $unit = $this->route('unit');

        return [
            'name' => [
                'required', 'string', 'max:64',
                Rule::unique('master_units', 'name')->whereNull('deleted_at')->ignore($unit instanceof MasterUnit ? $unit->id : null),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
