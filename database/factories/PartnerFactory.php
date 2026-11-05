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

    /**
     * Mitra bertelepon (6.6c): teks bebas, bukan format baku.
     */
    public function withPhone(string $phone = '0812-3456-7890'): static
    {
        return $this->state(fn (): array => ['phone' => $phone]);
    }
}
