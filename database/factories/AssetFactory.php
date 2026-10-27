<?php

namespace Database\Factories;

use App\Enums\AcquisitionSource;
use App\Enums\TaxGroup;
use App\Models\Asset;
use App\Models\Division;
use App\Models\Location;
use App\Models\MasterCategory;
use App\Models\MasterItem;
use App\Models\MasterStatus;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Bawaan: aset final di tenant baru, lengkap dengan Kategori Induk, Sub-kategori,
 * Jenis Barang, Ruangan, Divisi, dan status. Beri `tenant_id` sendiri untuk
 * memakai tenant tertentu; Jenis Barang, Ruangan, dan Divisi ikut tenant itu.
 *
 * Nomor aset dibuat unik langsung, tanpa lewat penghitung. Test yang
 * menguji penomoran memakai `AssetNumberIssuer`, bukan pabrik ini.
 *
 * @extends Factory<Asset>
 */
class AssetFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'master_category_id' => fn (): string => MasterCategory::factory()->create()->id,
            'master_item_id' => fn (array $attributes): string => MasterItem::factory()->create([
                'tenant_id' => $attributes['tenant_id'],
                'master_category_id' => MasterCategory::factory()->sub(
                    MasterCategory::query()->whereKey($attributes['master_category_id'])->firstOrFail()
                )->create()->id,
            ])->id,
            'asset_number' => fn (array $attributes): string => sprintf(
                '%s-%s-%06d-%d',
                Tenant::query()->whereKey($attributes['tenant_id'])->firstOrFail()->code,
                MasterCategory::query()->whereKey($attributes['master_category_id'])->firstOrFail()->code,
                fake()->unique()->numberBetween(1, 999999),
                fake()->numberBetween(2000, 2026),
            ),
            'location_id' => fn (array $attributes): string => Location::factory()->room(
                Location::factory()->create(['tenant_id' => $attributes['tenant_id']])
            )->create()->id,
            'division_id' => fn (array $attributes): string => Division::factory()->create([
                'tenant_id' => $attributes['tenant_id'],
            ])->id,
            'brand' => fake()->company(),
            'model_type' => fake()->bothify('Tipe ??-##'),
            'serial_number' => fake()->bothify('SN-####-????'),
            'master_status_id' => fn (): string => MasterStatus::factory()->create()->id,
            'is_on_loan' => false,
            'active_purchase_order_id' => null,
            'unit_type' => Asset::UNIT_BENDA_SENDIRI,
            'acquired_day' => 15,
            'acquired_month' => 3,
            'acquired_year' => 2024,
            'purchase_price' => '1000000.00',
            'other_costs' => '0.00',
            'acquisition_value' => '1000000.00',
            'useful_life_years' => 5,
            'tax_group' => TaxGroup::I,
            'acquisition_source' => AcquisitionSource::Pembelian,
        ];
    }
}
