<?php

namespace App\Http\Requests\Movements;

use App\Support\Assets\AssetMover;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Isian Pemindahan Massal (SCR-F03, checkpoint 5.3, BR-136, batas 100 = G-79 sepola BR-157): daftar aset, masing-masing
 * dengan Ruangan tujuan, Alasan, dan lokasi yang dilihat pengguna (per aset). Wewenang diputuskan
 * middleware `can:asset.move`, setara `AssetPolicy::move` per aset (pemegang kapabilitas yang sama).
 *
 * Sengaja hanya bentuk isian: maksimum 100 aset, uuid, tanpa ulangan. Keberadaan aset, tenant,
 * dan seluruh larangan bisnis ditegakkan {@see AssetMover::moveMany()} per aset terhadap baris
 * yang terkunci -- tidak ada aturan `exists` yang bisa basi atau membocorkan keberadaan aset.
 */
class StoreBulkTransferRequest extends FormRequest
{
    /**
     * Semua uuid dijadikan huruf kecil sebelum `distinct`, supaya id yang sama berbeda huruf
     * tertangkap sebagai ulangan.
     */
    protected function prepareForValidation(): void
    {
        $items = $this->input('items');

        if (! is_array($items)) {
            return;
        }

        $this->merge([
            'items' => array_map(function (mixed $item): mixed {
                if (! is_array($item)) {
                    return $item;
                }

                foreach (['asset_id', 'to_location_id', 'master_transfer_reason_id', 'expected_location_id'] as $key) {
                    if (isset($item[$key]) && is_string($item[$key])) {
                        $item[$key] = strtolower($item[$key]);
                    }
                }

                return $item;
            }, $items),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:'.AssetMover::MAX_BULK_ASSETS],
            'items.*' => ['required', 'array'],
            'items.*.asset_id' => ['required', 'string', 'uuid', 'distinct'],
            'items.*.to_location_id' => ['required', 'string', 'uuid'],
            'items.*.master_transfer_reason_id' => ['required', 'string', 'uuid'],
            'items.*.expected_location_id' => ['required', 'string', 'uuid'],
            'audit_period_confirmed' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Dipasang per request, bukan di blok `custom` global `lang/id/validation.php`
     * (pola ChildItemRules::prohibitedMessages()).
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.max' => __('ui.movement_bulk.validation.items_max', ['max' => AssetMover::MAX_BULK_ASSETS]),
            'items.*.asset_id.distinct' => __('ui.movement_bulk.validation.duplicate_asset'),
        ];
    }
}
