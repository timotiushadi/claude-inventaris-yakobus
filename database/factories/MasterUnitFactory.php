<?php

namespace Database\Factories;

use App\Models\MasterUnit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MasterUnit>
 */
class MasterUnitFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->word(),
            'is_active' => true,
        ];
    }
}
