<?php

namespace Database\Factories;

use App\Models\Partner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Partner>
 */
class PartnerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'role' => fake()->randomElement([Partner::ROLE_SUPPLIER, Partner::ROLE_VENDOR, Partner::ROLE_BOTH]),
            'work_category' => fake()->words(2, true),
            'bank_account' => fake()->creditCardType().' '.fake()->numerify('###-###-####'),
            'contact_pic' => fake()->name(),
            'phone' => null,
            'address' => fake()->address(),
            'is_active' => true,
        ];
    }
}
