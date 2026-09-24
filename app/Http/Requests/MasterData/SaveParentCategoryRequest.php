<?php

namespace App\Http\Requests\MasterData;

use App\Enums\TaxGroup;
use App\Http\Requests\MasterData\Concerns\ValidatesCategoryUnit;
use App\Models\MasterCategory;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Tambah/ubah Kategori Induk (SCR-L02). Kategori Induk wajib mengisi seluruh
 * kolom yang diwariskan (BR-174), karena Sub-kategori membacanya.
 *
 * - Kode tiga digit kelipatan sepuluh, 010-990 (BR-162, 3.3-A1), unik
 *   termasuk kode kategori yang sudah dibuang -- kode muncul di nomor aset.
 * - Kode yang sudah terpakai aset ditolak diubah (BR-03).
 * - Satuan dipilih dari satuan aktif (BR-177); satuan kategori yang sudah
 *   nonaktif tetap boleh dipertahankan.
 */
class SaveParentCategoryRequest extends FormRequest
{
    use ValidatesCategoryUnit;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $category = $this->route('category');
        $current = $category instanceof MasterCategory ? $category : null;

        return [
            'code' => [
                'required', 'string', 'regex:/^(0[1-9]|[1-9][0-9])0$/',
                Rule::unique('master_categories', 'code')->ignore($current?->id),
                function (string $attribute, mixed $value, Closure $fail) use ($current): void {
                    if ($current !== null && $value !== $current->code && $current->codeIsLocked()) {
                        $fail(__('validation.custom.category_code.locked'));
                    }
                },
            ],
            'name' => [
                'required', 'string', 'max:64',
                Rule::unique('master_categories', 'name')->whereNull('parent_id')->whereNull('deleted_at')->ignore($current?->id),
            ],
            'master_unit_id' => ['required', 'string', $this->categoryUnitRule($current?->master_unit_id)],
            'requires_photo' => ['required', 'boolean'],
            'default_useful_life_years' => ['required', 'integer', 'between:1,100'],
            'default_tax_group' => ['required', Rule::enum(TaxGroup::class)],
            'tax_group_reviewed' => ['required', 'boolean'],
            'needs_maintenance_schedule' => ['required', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => __('validation.custom.category_code.format'),
        ];
    }
}
