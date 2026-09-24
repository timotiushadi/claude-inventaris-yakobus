<?php

namespace App\Http\Requests\MasterData;

use App\Models\MasterStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Tambah/ubah Status Aset (SCR-L07). Status tambahan wajib menyatakan ketiga
 * penanda (BR-164). Status bawaan hanya boleh berganti nama (keputusan
 * 3.2-D1): penanda dan saklar aktif yang dikirim untuknya ditolak, bukan
 * diabaikan diam-diam.
 */
class SaveStatusRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $status = $this->route('status');
        $isSystem = $status instanceof MasterStatus && $status->is_system;
        $flagRule = $isSystem ? ['prohibited'] : ['required', 'boolean'];

        return [
            'name' => [
                'required', 'string', 'max:64',
                Rule::unique('master_statuses', 'name')->whereNull('deleted_at')->ignore($status instanceof MasterStatus ? $status->id : null),
            ],
            'dihitung_aset_aktif' => $flagRule,
            'wajib_diaudit' => $flagRule,
            'mengunci_transaksi' => $flagRule,
            'is_active' => $isSystem ? ['prohibited'] : ['sometimes', 'boolean'],
        ];
    }
}
