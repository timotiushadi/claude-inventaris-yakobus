<?php

namespace Database\Factories;

use App\Models\MasterStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Status tambahan buatan Admin secara bawaan; pakai state `system()` untuk
 * status bawaan.
 *
 * @extends Factory<MasterStatus>
 */
class MasterStatusFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'dihitung_aset_aktif' => true,
            'wajib_diaudit' => true,
            'mengunci_transaksi' => false,
            'is_system' => false,
            'is_active' => true,
        ];
    }

    public function system(): static
    {
        return $this->state(['is_system' => true]);
    }
}
