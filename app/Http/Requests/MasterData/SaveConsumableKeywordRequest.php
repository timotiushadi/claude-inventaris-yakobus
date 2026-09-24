<?php

namespace App\Http\Requests\MasterData;

use App\Models\MasterConsumableKeyword;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Tambah/ubah kata kunci barang habis pakai (SCR-L13). Kata kunci disimpan
 * huruf kecil supaya pencocokan dan keunikan tidak bergantung kapitalisasi.
 */
class SaveConsumableKeywordRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('keyword'))) {
            $this->merge(['keyword' => mb_strtolower(trim($this->input('keyword')))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $keyword = $this->route('keyword');

        return [
            'keyword' => [
                'required', 'string', 'max:64',
                Rule::unique('master_consumable_keywords', 'keyword')->whereNull('deleted_at')->ignore($keyword instanceof MasterConsumableKeyword ? $keyword->id : null),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
