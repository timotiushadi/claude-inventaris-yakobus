<?php

namespace Database\Factories;

use App\Enums\CustomFieldType;
use App\Models\CategoryCustomField;
use App\Models\MasterCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Bawaan: field Teks opsional di Kategori Induk baru.
 *
 * @extends Factory<CategoryCustomField>
 */
class CategoryCustomFieldFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'master_category_id' => MasterCategory::factory(),
            'name' => fake()->unique()->words(2, true),
            'data_type' => CustomFieldType::Text,
            'options' => null,
            'is_required' => false,
            'sort_order' => 1,
            'is_active' => true,
        ];
    }

    /**
     * @param  list<string>  $options
     */
    public function choice(array $options): static
    {
        return $this->state(fn (): array => ['data_type' => CustomFieldType::Choice, 'options' => $options]);
    }
}
