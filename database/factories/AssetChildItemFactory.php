<?php

namespace Database\Factories;

use App\Enums\ChildItemType;
use App\Enums\IntervalBasis;
use App\Enums\IntervalType;
use App\Models\Asset;
use App\Models\AssetChildItem;
use App\Models\MasterStatus;
use App\Models\MasterUnit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Item Anak di tenant milik asetnya. Bawaan Tipe A; pakai `typeB()` untuk
 * Tipe B. Baris dibuat langsung, tanpa lewat penulis resmi (penuntasan /
 * perubahan status); test yang menguji penulis memakai kelasnya, bukan pabrik
 * ini.
 *
 * @extends Factory<AssetChildItem>
 */
class AssetChildItemFactory extends Factory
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
            'type' => ChildItemType::A,
            'name' => fake()->words(2, true),
            'is_active' => true,
            'interval_type' => IntervalType::Year,
            'interval_value' => 1,
            'interval_basis' => IntervalBasis::DueDate,
            'due_date' => '2026-03-17',
        ];
    }

    /**
     * Kewajiban Berjadwal yang belum dituntaskan.
     */
    public function typeA(): static
    {
        return $this->state(fn (): array => [
            'type' => ChildItemType::A,
            'interval_type' => IntervalType::Year,
            'interval_value' => 1,
            'interval_basis' => IntervalBasis::DueDate,
            'due_date' => '2026-03-17',
            'paid_date' => null,
            'next_due_date' => null,
            'quantity' => null,
            'master_unit_id' => null,
            'master_status_id' => null,
        ]);
    }

    /**
     * Komponen Fisik: jumlah, satuan, dan status sendiri.
     */
    public function typeB(): static
    {
        return $this->state(fn (): array => [
            'type' => ChildItemType::B,
            'interval_type' => null,
            'interval_value' => null,
            'interval_basis' => null,
            'anchor_day' => null,
            'anchor_month' => null,
            'due_date' => null,
            'paid_date' => null,
            'next_due_date' => null,
            'quantity' => 2,
            'master_unit_id' => fn (): string => MasterUnit::factory()->create()->id,
            'master_status_id' => fn (): string => MasterStatus::factory()->create()->id,
        ]);
    }
}
