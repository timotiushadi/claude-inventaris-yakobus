<?php

namespace Database\Factories;

use App\Models\Asset;
use App\Models\AssetCustomFieldValue;
use App\Models\CategoryCustomField;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Nilai Custom Field satu aset, di tenant milik asetnya. Baris dibuat
 * langsung, tanpa lewat finalisasi aset; field-nya tidak dicocokkan dengan
 * kategori aset (test yang menguji aturan itu memakai `AssetFinalizer`).
 *
 * @extends Factory<AssetCustomFieldValue>
 */
class AssetCustomFieldValueFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'asset_id' => Asset::factory(),
            'tenant_id' => fn (array $attributes): string => Asset::query()
                ->withoutGlobalScopes()->whereKey($attributes['asset_id'])->valueOrFail('tenant_id'),
            'category_custom_field_id' => CategoryCustomField::factory(),
            'value' => fake()->word(),
        ];
    }
}
