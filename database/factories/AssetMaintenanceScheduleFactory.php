<?php

namespace Database\Factories;

use App\Enums\IntervalBasis;
use App\Enums\IntervalType;
use App\Models\Asset;
use App\Models\AssetMaintenanceSchedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Jadwal Pemeliharaan di tenant milik asetnya. Baris dibuat langsung, tanpa
 * lewat penulis resmi; test yang menguji penulis memakai kelasnya, bukan
 * pabrik ini. Bawaan: bulanan tiap 3 bulan berbasis tenggat, tenggat pertama
 * 2026-11-30 (jangkar hari 30, sesuai tenggat itu).
 *
 * @extends Factory<AssetMaintenanceSchedule>
 */
class AssetMaintenanceScheduleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'asset_id' => Asset::factory(),
            'tenant_id' => fn (array $attributes): string => Asset::query()
                ->withoutGlobalScopes()->whereKey($attributes['asset_id'])->valueOrFail('tenant_id'),
            'interval_type' => IntervalType::Month,
            'interval_value' => 3,
            'interval_basis' => IntervalBasis::DueDate,
            'anchor_day' => 30,
            'anchor_month' => null,
            'last_maintained_at' => null,
            'next_due_at' => '2026-11-30',
            'is_active' => true,
        ];
    }

    /**
     * Jadwal nonaktif.
     */
    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
