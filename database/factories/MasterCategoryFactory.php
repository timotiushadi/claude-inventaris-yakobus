<?php

namespace Database\Factories;

use App\Enums\TaxGroup;
use App\Models\MasterCategory;
use App\Models\MasterUnit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Bawaan: Kategori Induk lengkap. {@see sub()} membuat Sub-kategori yang
 * mewarisi seluruh nilai induknya.
 *
 * @extends Factory<MasterCategory>
 */
class MasterCategoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'parent_id' => null,
            'code' => str_pad((string) (fake()->unique()->numberBetween(1, 99) * 10), 3, '0', STR_PAD_LEFT),
            'name' => fake()->unique()->words(2, true),
            'master_unit_id' => MasterUnit::factory(),
            'requires_photo' => false,
            'default_useful_life_years' => 5,
            'default_tax_group' => TaxGroup::I,
            'tax_group_reviewed' => false,
            'needs_maintenance_schedule' => false,
            'is_active' => true,
        ];
    }

    public function sub(MasterCategory $parent): static
    {
        return $this->state(fn (): array => [
            'parent_id' => $parent->id,
            'code' => null,
            'master_unit_id' => null,
            'requires_photo' => null,
            'default_useful_life_years' => null,
            'default_tax_group' => null,
            'needs_maintenance_schedule' => null,
        ]);
    }
}
