<?php

namespace App\Http\Requests\MasterData;

use App\Enums\TaxGroup;
use App\Http\Requests\MasterData\Concerns\ValidatesCategoryUnit;
use App\Models\MasterCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Tambah/ubah Sub-kategori (SCR-L03). Kolom yang diwariskan boleh kosong --
 * kosong berarti "ikuti Kategori Induk" (BR-174). Nama unik di antara
 * Sub-kategori satu Kategori Induk yang belum dibuang. Kategori Induk tidak
 * dikirim: diambil dari rute saat menambah dan tetap saat mengubah.
 */
class SaveSubcategoryRequest extends FormRequest
{
    use ValidatesCategoryUnit;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $current = $this->route('subcategory');
        $current = $current instanceof MasterCategory ? $current : null;
        $parent = $current !== null ? $current->parent_id : $this->route('category');
        $parentId = $parent instanceof MasterCategory ? $parent->id : $parent;

        return [
            'name' => [
                'required', 'string', 'max:64',
                Rule::unique('master_categories', 'name')->where('parent_id', $parentId)->whereNull('deleted_at')->ignore($current?->id),
            ],
            'master_unit_id' => ['nullable', 'string', $this->categoryUnitRule($current?->master_unit_id)],
            'requires_photo' => ['nullable', 'boolean'],
            'default_useful_life_years' => ['nullable', 'integer', 'between:1,100'],
            'default_tax_group' => ['nullable', Rule::enum(TaxGroup::class)],
            'tax_group_reviewed' => ['required', 'boolean'],
            'needs_maintenance_schedule' => ['nullable', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
