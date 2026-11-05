<?php

namespace App\Http\Requests\PurchaseOrders;

use App\Policies\PurchaseOrderPolicy;
use App\Support\PurchaseOrders\PurchaseOrderFiles;
use App\Support\PurchaseOrders\PurchaseOrderRules;
use App\Support\PurchaseOrders\PurchaseOrderWriter;
use Closure;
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
        $start = $this->input('planned_start_date');
        $bounds = ['after_or_equal:'.PurchaseOrderRules::PLAN_YEAR_MIN.'-01-01', 'before_or_equal:'.PurchaseOrderRules::PLAN_YEAR_MAX.'-12-31'];

        return [
            'mitra_id' => ['required', 'string', 'uuid'],
            'subject' => ['required', 'string', 'max:'.PurchaseOrderRules::SUBJECT_MAX],
            'planned_start_date' => ['nullable', 'date_format:Y-m-d', 'required_with:planned_end_date', ...$bounds],
            'planned_end_date' => ['nullable', 'date_format:Y-m-d', 'required_with:planned_start_date', ...$bounds, function (string $attribute, mixed $value, Closure $fail) use ($start): void {
                // Hanya dibandingkan bila kedua sisi tanggal sah; selain itu galatnya sudah dilaporkan aturan di atas.
                if (PurchaseOrderRules::isPlanDate($start) && PurchaseOrderRules::isPlanDate($value) && $value < $start) {
                    $fail(__('validation.custom.purchase_order_form.plan_end_before_start'));
                }
            }],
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
            'subject.required' => __($form.'subject_required'),
            'subject.string' => __($form.'subject_required'),
            'subject.max' => __($form.'subject_too_long', ['max' => PurchaseOrderRules::SUBJECT_MAX]),
            'planned_start_date.date_format' => __($form.'plan_date_invalid', ['min' => PurchaseOrderRules::PLAN_YEAR_MIN, 'max' => PurchaseOrderRules::PLAN_YEAR_MAX]),
            'planned_start_date.after_or_equal' => __($form.'plan_date_invalid', ['min' => PurchaseOrderRules::PLAN_YEAR_MIN, 'max' => PurchaseOrderRules::PLAN_YEAR_MAX]),
            'planned_start_date.before_or_equal' => __($form.'plan_date_invalid', ['min' => PurchaseOrderRules::PLAN_YEAR_MIN, 'max' => PurchaseOrderRules::PLAN_YEAR_MAX]),
            'planned_start_date.required_with' => __($form.'plan_pair_required'),
            'planned_end_date.date_format' => __($form.'plan_date_invalid', ['min' => PurchaseOrderRules::PLAN_YEAR_MIN, 'max' => PurchaseOrderRules::PLAN_YEAR_MAX]),
            'planned_end_date.after_or_equal' => __($form.'plan_date_invalid', ['min' => PurchaseOrderRules::PLAN_YEAR_MIN, 'max' => PurchaseOrderRules::PLAN_YEAR_MAX]),
            'planned_end_date.before_or_equal' => __($form.'plan_date_invalid', ['min' => PurchaseOrderRules::PLAN_YEAR_MIN, 'max' => PurchaseOrderRules::PLAN_YEAR_MAX]),
            'planned_end_date.required_with' => __($form.'plan_pair_required'),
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
