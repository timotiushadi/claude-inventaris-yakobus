<?php

namespace App\Http\Requests\Assets;

use App\Support\Assets\AssetStatusChanger;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Isian Ubah Status Aset (SCR-C16): status tujuan dari master dan catatan
 * wajib. Wewenang diputuskan middleware `can:changeStatus,asset`; aturan
 * status (berbeda, aktif, bukan milik proses) ditegakkan
 * {@see AssetStatusChanger}.
 */
class ChangeAssetStatusRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('note'))) {
            $this->merge(['note' => trim($this->input('note'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status_id' => ['required', 'string', Rule::exists('master_statuses', 'id')],
            'note' => ['required', 'string', 'max:1000'],
        ];
    }
}
