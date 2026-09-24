<?php

namespace Database\Factories;

use App\Models\MasterCategory;
use App\Models\MasterItem;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Bawaan: Jenis Barang di Sub-kategori baru (di bawah Kategori Induk baru)
 * dan tenant baru. Uji yang memakai tenant aktif sebaiknya memberi
 * `tenant_id` sendiri.
 *
 * @extends Factory<MasterItem>
 */
class MasterItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'master_category_id' => fn (): string => MasterCategory::factory()
                ->sub(MasterCategory::factory()->create())
                ->create()->id,
            'name' => fake()->unique()->words(2, true),
            'is_active' => true,
        ];
    }
}
