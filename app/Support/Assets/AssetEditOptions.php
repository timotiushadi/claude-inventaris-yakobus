<?php

namespace App\Support\Assets;

use App\Contracts\MasterData\DonorVisibilityProvider;
use App\Models\Asset;
use App\Models\Division;
use App\Models\Donor;
use App\Models\MasterItem;
use App\Models\Partner;

/**
 * Pilihan dropdown Edit Aset untuk SATU aset (SCR-C11, checkpoint 4.4b).
 *
 * Yang ditawarkan untuk nilai baru hanya baris aktif (BR-08): Jenis Barang
 * dalam Sub-kategori aset yang sama, Divisi, Mitra Supplier, dan Donatur
 * (disaring BR-151). Rujukan yang sekarang dipakai aset ditambahkan walau
 * sudah nonaktif dan diberi `inactive: true`, supaya nilai sekarang tetap
 * tampil dan tidak hilang diam-diam saat form dibuka.
 */
class AssetEditOptions
{
    public function __construct(protected DonorVisibilityProvider $donorVisibility) {}

    /**
     * @return array{
     *     items: list<array{id: string, label: string, inactive: bool}>,
     *     divisions: list<array{id: string, label: string, inactive: bool}>,
     *     suppliers: list<array{id: string, label: string, inactive: bool}>,
     *     donors: list<array{id: string, label: string, inactive: bool}>
     * }
     */
    public function for(Asset $asset): array
    {
        $items = MasterItem::query()
            ->where('master_category_id', $asset->item->master_category_id)
            ->where('is_active', true)->orderBy('name')->get()
            ->map(fn (MasterItem $item): array => $this->option($item->id, $item->name))->values()->all();

        $divisions = Division::query()->where('is_active', true)->orderBy('name')->get()
            ->map(fn (Division $division): array => $this->option($division->id, $division->name))->values()->all();

        $suppliers = Partner::query()->active()
            ->whereIn('role', [Partner::ROLE_SUPPLIER, Partner::ROLE_BOTH])->orderBy('name')->get()
            ->map(fn (Partner $partner): array => $this->option($partner->id, $partner->name))->values()->all();

        $donors = Donor::query()->active()->orderBy('name')->get()
            ->filter(fn (Donor $donor): bool => $this->donorVisibility->isVisibleInActiveTenant($donor->name))
            ->map(fn (Donor $donor): array => $this->option($donor->id, $donor->name))->values()->all();

        return [
            'items' => $this->withCurrent($items, $asset->item->id, $asset->item->name),
            'divisions' => $this->withCurrent($divisions, $asset->division->id, $asset->division->name),
            'suppliers' => $this->withCurrent($suppliers, $asset->mitra_id, Partner::withTrashed()->find($asset->mitra_id)?->name),
            'donors' => $this->withCurrent($donors, $asset->donor_id, Donor::withTrashed()->find($asset->donor_id)?->name),
        ];
    }

    /**
     * @return array{id: string, label: string, inactive: bool}
     */
    protected function option(string $id, string $label, bool $inactive = false): array
    {
        return ['id' => $id, 'label' => $label, 'inactive' => $inactive];
    }

    /**
     * @param  array<int, array{id: string, label: string, inactive: bool}>  $options
     * @return list<array{id: string, label: string, inactive: bool}>
     */
    protected function withCurrent(array $options, ?string $currentId, ?string $currentLabel): array
    {
        if ($currentId === null || $currentLabel === null || collect($options)->contains('id', $currentId)) {
            return array_values($options);
        }

        return [...$options, $this->option($currentId, $currentLabel, inactive: true)];
    }
}
