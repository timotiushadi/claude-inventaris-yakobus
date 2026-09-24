<?php

namespace Database\Factories;

use App\Models\MasterConsumableKeyword;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MasterConsumableKeyword>
 */
class MasterConsumableKeywordFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'keyword' => fake()->unique()->word(),
            'is_active' => true,
        ];
    }
}
