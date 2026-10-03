<?php

namespace App\Http\Requests\Assets;

use App\Support\Assets\ChildItems\ChildItemStatusChanger;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Isian Ubah Status Komponen (Item Anak Tipe B, checkpoint 4.5b): status
 * tujuan dari master, status yang dilihat pengguna (`expected_status_id`,
 * pencegah tabrakan dua pengubah), dan catatan wajib. Wewenang diputuskan
 * middleware `can:manageChildItems,asset`; aturan status (berbeda, aktif,
 * bukan milik proses) ditegakkan {@see ChildItemStatusChanger}.
 */
class ChangeChildItemStatusRequest extends FormRequest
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
            'expected_status_id' => ['required', 'string'],
            'note' => ['required', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['note.required' => __('validation.custom.child_item.note_required')];
    }
}
