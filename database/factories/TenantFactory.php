<?php

namespace Database\Factories;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => Str::upper(fake()->unique()->lexify('??')),
            'name' => 'Paroki '.fake()->city(),
            'type' => 'paroki',
            'color_token' => 'tenant-primary',
            'is_active' => true,
        ];
    }

    /**
     * Tenant berjenis kapel.
     */
    public function kapel(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => 'kapel',
            'name' => 'Kapel '.fake()->city(),
        ]);
    }

    /**
     * Tenant berjenis stasi.
     */
    public function stasi(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => 'stasi',
            'name' => 'Stasi '.fake()->city(),
        ]);
    }

    /**
     * Tenant yang dinonaktifkan.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
