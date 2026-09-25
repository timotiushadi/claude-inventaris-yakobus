<?php

namespace App\Support\Assets;

use App\Contracts\MasterData\DonorVisibilityProvider;
use App\Models\CategoryCustomField;
use App\Models\Division;
use App\Models\Donor;
use App\Models\Location;
use App\Models\MasterCategory;
use App\Models\MasterItem;
use App\Models\Partner;
use App\Support\MasterData\ItemNameChecker;

/**
 * Pilihan isian wizard Catat Aset (SCR-C04), checkpoint 4.2a. Hanya baris
 * aktif yang ditawarkan untuk data baru (BR-08); data induk bertenant dibaca
 * lewat `TenantScope`, donatur disaring BR-151.
 *
 * Nilai kategori yang diwariskan dibaca lewat
 * {@see MasterCategory::effectiveValues()} dan Custom Field lewat
 * {@see MasterCategory::effectiveCustomFields()} -- tidak ada aturan
 * pewarisan kedua di sini.
 */
class AssetWizardOptions
{
    public function __construct(
        protected DonorVisibilityProvider $donorVisibility,
        protected ItemNameChecker $itemNameChecker,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $keywords = $this->itemNameChecker->activeKeywords();
        $items = MasterItem::query()->where('is_active', true)->orderBy('name')->get()->groupBy('master_category_id');

        $parents = MasterCategory::query()
            ->whereNull('parent_id')->whereNotNull('code')->where('is_active', true)
            ->with(['children' => fn ($query) => $query->where('is_active', true)->orderBy('name')])
            ->orderBy('code')
            ->get();

        return [
            'categories' => $parents->map(fn (MasterCategory $parent): array => [
                'id' => $parent->id,
                'code' => $parent->code,
                'name' => $parent->name,
                'subcategories' => $parent->children->map(fn (MasterCategory $sub): array => $this->subcategory($sub, $items->get($sub->id, collect())->all(), $keywords))->values()->all(),
            ])->filter(fn (array $parent): bool => $parent['subcategories'] !== [])->values()->all(),
            'rooms' => Location::query()
                ->where('level', Location::LEVEL_RUANGAN)->where('is_active', true)
                ->with('parent')->orderBy('room_number')->get()
                ->map(fn (Location $room): array => [
                    'id' => $room->id,
                    'label' => "{$room->room_number} · {$room->name}",
                ])->all(),
            'divisions' => Division::query()->where('is_active', true)->orderBy('name')->get()
                ->map(fn (Division $division): array => ['id' => $division->id, 'label' => $division->name])->all(),
            'suppliers' => Partner::query()->active()
                ->whereIn('role', [Partner::ROLE_SUPPLIER, Partner::ROLE_BOTH])->orderBy('name')->get()
                ->map(fn (Partner $partner): array => ['id' => $partner->id, 'label' => $partner->name])->all(),
            'donors' => Donor::query()->active()->orderBy('name')->get()
                ->filter(fn (Donor $donor): bool => $this->donorVisibility->isVisibleInActiveTenant($donor->name))
                ->map(fn (Donor $donor): array => ['id' => $donor->id, 'label' => $donor->name])->values()->all(),
        ];
    }

    /**
     * @param  array<int, MasterItem>  $items
     * @param  list<string>  $keywords
     * @return array<string, mixed>
     */
    protected function subcategory(MasterCategory $sub, array $items, array $keywords): array
    {
        $effective = $sub->effectiveValues();

        return [
            'id' => $sub->id,
            'name' => $sub->name,
            'requires_photo' => (bool) $effective['requires_photo']['value'],
            'default_useful_life_years' => $effective['default_useful_life_years']['value'],
            'default_tax_group' => $effective['default_tax_group']['value']?->value,
            'custom_fields' => $sub->effectiveCustomFields()->map(fn (array $entry): array => $this->customField($entry['field']))->all(),
            'items' => array_map(fn (MasterItem $item): array => [
                'id' => $item->id,
                'name' => $item->name,
                'consumable_keywords' => $this->itemNameChecker->matchedKeywords($item->name, $keywords),
            ], $items),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function customField(CategoryCustomField $field): array
    {
        return [
            'id' => $field->id,
            'name' => $field->name,
            'data_type' => $field->data_type->value,
            'options' => $field->options ?? [],
            'is_required' => $field->is_required,
        ];
    }
}
