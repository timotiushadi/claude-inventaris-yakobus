<?php

namespace App\Http\Requests\PurchaseOrders;

use App\Policies\PurchaseOrderPolicy;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\PurchaseOrders\PurchaseOrderRules;
use App\Support\PurchaseOrders\PurchaseOrderWriter;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Isian bersama Buat dan Ubah Draft PO (checkpoint 6.5a, FR-13, D-4, K-5 a). Wewenang diputuskan middleware
 * `can:create`/`can:updateDraft` ({@see PurchaseOrderPolicy}). Hanya BENTUK isian: keberadaan Mitra dan
 * aset, tenant, status aset, dan klaim PO lain ditegakkan {@see PurchaseOrderWriter} terhadap baris terkunci, jadi
 * tidak ada aturan `exists` yang bisa basi di sini. Multipart (berkas penawaran). Pesan khusus dipasang per request
 * (termasuk `prohibited`), bukan di blok `custom` global.
 */
abstract class SavePurchaseOrderDraftRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['mitra_id'] as $key) {
            if (is_string($this->input($key))) {
                $this->merge([$key => strtolower($this->input($key))]);
            }
        }

        $items = $this->input('items');

        if (is_array($items)) {
            $this->merge(['items' => array_map(
                fn (mixed $item): mixed => is_array($item) && is_string($item['asset_id'] ?? null) ? [...$item, 'asset_id' => strtolower($item['asset_id'])] : $item,
                $items,
            )]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function sharedRules(): array
    {
        return [
            'mitra_id' => ['required', 'string', 'uuid'],
            'note' => ['nullable', 'string', 'max:'.PurchaseOrderRules::NOTE_MAX],
            'items' => ['required', 'array', 'min:'.PurchaseOrderRules::MIN_ITEMS, 'max:'.PurchaseOrderRules::MAX_ITEMS],
            'items.*.asset_id' => ['required', 'string', 'uuid', 'distinct'],
            'items.*.unit_price' => ['required', 'regex:'.PurchaseOrderRules::PRICE_PATTERN],
            'items.*.quantity' => ['required', 'integer', 'min:'.PurchaseOrderRules::QUANTITY_MIN, 'max:'.PurchaseOrderRules::QUANTITY_MAX],
            'items.*.note' => ['nullable', 'string', 'max:'.PurchaseOrderRules::ITEM_NOTE_MAX],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $form = 'validation.custom.purchase_order_form.';

        return [
            'po_type.required' => __($form.'type_invalid'),
            'po_type.in' => __($form.'type_invalid'),
            'po_type.prohibited' => __($form.'type_prohibited'),
            'mitra_id.required' => __($form.'mitra_required'),
            'mitra_id.uuid' => __($form.'mitra_required'),
            'problem_description.required' => __($form.'problem_required'),
            'problem_description.max' => __($form.'problem_too_long', ['max' => PurchaseOrderRules::PROBLEM_MAX]),
            'note.max' => __($form.'note_too_long', ['max' => PurchaseOrderRules::NOTE_MAX]),
            'offer.required' => __($form.'offer_required'),
            'offer.prohibited' => __($form.'offer_prohibited'),
            'offer.file' => __($form.'offer_type'),
            'offer.mimes' => __($form.'offer_type'),
            'offer.max' => __($form.'offer_size', ['max' => max(1, intdiv((int) config('inventory.purchase_order_offer.max_kb'), 1024))]),
            'items.required' => __($form.'items_required'),
            'items.array' => __($form.'items_required'),
            'items.min' => __($form.'items_required'),
            'items.max' => __($form.'items_max', ['max' => PurchaseOrderRules::MAX_ITEMS]),
            'items.*.asset_id.required' => __($form.'asset_required'),
            'items.*.asset_id.uuid' => __($form.'asset_required'),
            'items.*.asset_id.distinct' => __($form.'asset_duplicate'),
            'items.*.unit_price.required' => __($form.'price_invalid'),
            'items.*.unit_price.regex' => __($form.'price_invalid'),
            'items.*.quantity.required' => __($form.'quantity_invalid', ['min' => PurchaseOrderRules::QUANTITY_MIN, 'max' => PurchaseOrderRules::QUANTITY_MAX]),
            'items.*.quantity.integer' => __($form.'quantity_invalid', ['min' => PurchaseOrderRules::QUANTITY_MIN, 'max' => PurchaseOrderRules::QUANTITY_MAX]),
            'items.*.quantity.min' => __($form.'quantity_invalid', ['min' => PurchaseOrderRules::QUANTITY_MIN, 'max' => PurchaseOrderRules::QUANTITY_MAX]),
            'items.*.quantity.max' => __($form.'quantity_invalid', ['min' => PurchaseOrderRules::QUANTITY_MIN, 'max' => PurchaseOrderRules::QUANTITY_MAX]),
            'items.*.note.max' => __($form.'item_note_too_long', ['max' => PurchaseOrderRules::ITEM_NOTE_MAX]),
            'expected_revision.required' => __($form.'expected_revision_required'),
            'expected_revision.integer' => __($form.'expected_revision_required'),
            'expected_revision.min' => __($form.'expected_revision_required'),
        ];
    }

    /**
     * Aturan berkas penawaran, sesudah jenis PO diketahui (Insidental wajib, Rutin dilarang).
     *
     * @return list<mixed>
     */
    protected function offerRules(bool $isInsidental, bool $required): array
    {
        if (! $isInsidental) {
            return ['prohibited'];
        }

        return [$required ? 'required' : 'nullable', ...PurchaseOrderFiles::uploadRules()];
    }
}
