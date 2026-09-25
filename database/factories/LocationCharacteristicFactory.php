<?php

namespace Database\Factories;

use App\Models\Location;
use App\Models\LocationCharacteristic;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LocationCharacteristic>
 */
class LocationCharacteristicFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'location_id' => Location::factory()->room(Location::factory()->create()),
            'name' => fake()->unique()->words(2, true),
            'quantity' => fake()->randomFloat(2, 1, 200),
            'unit' => fake()->randomElement(['unit', 'm²', 'buah', 'titik']),
            'notes' => null,
        ];
    }
}
