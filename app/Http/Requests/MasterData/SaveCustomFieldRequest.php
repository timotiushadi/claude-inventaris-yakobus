<?php

namespace App\Http\Requests\MasterData;

use App\Enums\CustomFieldType;
use App\Models\CategoryCustomField;
use App\Models\MasterCategory;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Tambah/ubah Custom Field (SCR-L05, FR-02, checkpoint 3.3b). Admin saja;
 * wewenang diperiksa middleware rute.
 *
 * - Nama unik di antara field satu kategori yang belum dibuang, huruf
 *   besar/kecil diabaikan. Nama yang sama di Induk dan Sub-kategori justru
 *   diizinkan: itulah cara Sub-kategori menimpa definisi Induk (3.3-C1).
 * - Tipe data field yang sudah dipakai aset tidak dapat diubah (3.3b-C).
 * - Tipe Pilihan memuat 2-20 pilihan, tiap pilihan paling banyak 64 huruf,
 *   tidak boleh kembar. Form mengirimnya sebagai teks satu pilihan per
 *   baris (`options_text`); di sini dipecah jadi daftar.
 * - `sort_order` kosong berarti taruh di urutan terakhir (diisi kontroler).
 */
class SaveCustomFieldRequest extends FormRequest
{
    public const MIN_OPTIONS = 2;

    public const MAX_OPTIONS = 20;

    protected function prepareForValidation(): void
    {
        $merge = [];

        if (is_string($this->input('name'))) {
            $merge['name'] = trim((string) preg_replace('/\s+/u', ' ', $this->input('name')));
        }

        if ($this->input('data_type') === CustomFieldType::Choice->value) {
            $text = $this->input('options_text', '');
            $lines = preg_split('/\R/u', is_string($text) ? $text : '') ?: [];
            $merge['options'] = array_values(array_filter(
                array_map(fn (string $line): string => trim($line), $lines),
                fn (string $line): bool => $line !== '',
            ));
        } else {
            $merge['options'] = null;
        }

        if ($this->input('sort_order') === '') {
            $merge['sort_order'] = null;
        }

        $this->merge($merge);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $field = $this->route('customField');
        $current = $field instanceof CategoryCustomField ? $field : null;
        $category = $this->route('category');
        $categoryId = $current !== null
            ? $current->master_category_id
            : ($category instanceof MasterCategory ? $category->id : null);

        return [
            'name' => [
                'required', 'string', 'max:64',
                function (string $attribute, mixed $value, Closure $fail) use ($categoryId, $current): void {
                    $taken = CategoryCustomField::query()
                        ->where('master_category_id', $categoryId)
                        ->when($current !== null, fn ($query) => $query->whereKeyNot($current?->id))
                        ->pluck('name')
                        ->contains(fn (string $name): bool => mb_strtolower($name) === mb_strtolower((string) $value));

                    if ($taken) {
                        $fail(__('validation.custom.custom_field.duplicate'));
                    }
                },
            ],
            'data_type' => [
                'required', Rule::enum(CustomFieldType::class),
                function (string $attribute, mixed $value, Closure $fail) use ($current): void {
                    if ($current !== null && $value !== $current->data_type->value && $current->typeIsLocked()) {
                        $fail(__('validation.custom.custom_field.type_locked'));
                    }
                },
            ],
            'options' => [
                'nullable', 'array',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($this->input('data_type') !== CustomFieldType::Choice->value) {
                        return;
                    }

                    $options = is_array($value) ? $value : [];

                    if (count($options) < self::MIN_OPTIONS || count($options) > self::MAX_OPTIONS) {
                        $fail(__('validation.custom.custom_field.options_required'));

                        return;
                    }

                    if (count(array_unique(array_map('mb_strtolower', $options))) !== count($options)) {
                        $fail(__('validation.custom.custom_field.options_distinct'));
                    }
                },
            ],
            'options.*' => ['string', 'max:64'],
            'is_required' => ['required', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'between:1,999'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
