<?php

namespace Database\Factories;

use App\Models\Tenant;
use App\Models\TransferReason;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Bawaan: tenant baru. Uji yang memakai tenant aktif sebaiknya memberi
 * `tenant_id` sendiri.
 *
 * @extends Factory<TransferReason>
 */
class TransferReasonFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'name' => fake()->unique()->words(2, true),
            'is_active' => true,
        ];
    }
}
