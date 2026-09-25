<?php

namespace Database\Factories;

use App\Models\Borrower;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Bawaan: tenant baru. Uji yang memakai tenant aktif sebaiknya memberi
 * `tenant_id` sendiri.
 *
 * @extends Factory<Borrower>
 */
class BorrowerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'name' => fake()->unique()->words(2, true),
            'institution' => fake()->company(),
            'phone' => fake()->numerify('08##########'),
            'address' => fake()->address(),
            'is_active' => true,
        ];
    }
}
