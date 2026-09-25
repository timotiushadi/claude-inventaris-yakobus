<?php

namespace Database\Factories;

use App\Models\Location;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Bawaan: Lokasi Utama baru (tenant baru, `parent_id` null). Gunakan
 * `->room($mainLocation)` untuk membuat Ruangan di bawah induk tertentu.
 *
 * @extends Factory<Location>
 */
class LocationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'parent_id' => null,
            'code' => fake()->unique()->numerify('#0'),
            'name' => fake()->unique()->city(),
            'is_active' => true,
        ];
    }

    /**
     * @return Factory<Location>
     */
    public function room(Location $mainLocation): Factory
    {
        return $this->state(fn (): array => [
            'tenant_id' => $mainLocation->tenant_id,
            'parent_id' => $mainLocation->id,
            'code' => Location::nextRoomCodeSuggestion($mainLocation->id),
            'name' => fake()->unique()->words(2, true),
        ]);
    }
}
