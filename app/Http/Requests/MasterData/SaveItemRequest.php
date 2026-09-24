<?php

namespace App\Http\Requests\MasterData;

use App\Models\MasterCategory;
use App\Models\MasterItem;
use App\Support\MasterData\ItemNameChecker;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Tambah/ubah Jenis Barang (SCR-L04). Wewenang tambah dan ganti nama:
 * `master.item-type.create` (Admin dan Inventaris, keputusan 3.3b-A),
 * diperiksa middleware rute. Status aktif hanya boleh diubah pemegang
 * `master.other.manage` (Admin).
 *
 * Nama yang persis sama dalam Sub-kategori yang sama ditolak di sini (3.3-D1);
 * peringatan "mirip" dan kata kunci habis pakai ditangani kontroler, karena
 * bukan kegagalan validasi. Sub-kategori tidak dikirim: diambil dari rute
 * saat menambah dan tetap saat mengubah.
 */
class SaveItemRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim((string) preg_replace('/\s+/u', ' ', $this->input('name')))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $item = $this->route('item');
        $item = $item instanceof MasterItem ? $item : null;
        $subcategory = $this->route('subcategory');
        $categoryId = $item !== null
            ? $item->master_category_id
            : ($subcategory instanceof MasterCategory ? $subcategory->id : null);

        $canToggleActive = Gate::forUser($this->user())->allows('master.other.manage');

        return [
            'name' => [
                'required', 'string', 'max:100',
                function (string $attribute, mixed $value, Closure $fail) use ($categoryId, $item): void {
                    if ($categoryId !== null && app(ItemNameChecker::class)->findExact((string) $value, $categoryId, $item?->id) !== null) {
                        $fail(__('validation.custom.item_name.duplicate'));
                    }
                },
            ],
            'is_active' => $canToggleActive ? ['sometimes', 'boolean'] : ['prohibited'],
            'confirm_name' => ['nullable', 'string'],
        ];
    }
}
