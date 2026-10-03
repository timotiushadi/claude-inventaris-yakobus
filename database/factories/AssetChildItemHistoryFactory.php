<?php

namespace Database\Factories;

use App\Enums\AssetStatusChangeSource;
use App\Enums\ChildItemType;
use App\Models\AssetChildItem;
use App\Models\AssetChildItemHistory;
use App\Models\MasterStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Baris riwayat Item Anak di tenant dan aset milik itemnya. Bawaan penuntasan
 * Tipe A (itemnya Tipe A); pakai `typeB()` untuk perubahan status Tipe B.
 * Baris dibuat langsung, tanpa memperbarui item induknya.
 *
 * @extends Factory<AssetChildItemHistory>
 */
class AssetChildItemHistoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'asset_child_item_id' => AssetChildItem::factory(),
            'asset_id' => fn (array $attributes): string => $this->itemOf($attributes)->asset_id,
            'tenant_id' => fn (array $attributes): string => $this->itemOf($attributes)->tenant_id,
            'type' => ChildItemType::A,
            'period_due_date' => '2026-03-17',
            'paid_date' => '2026-03-25',
            'next_due_date' => '2027-03-17',
            'cost' => '250000.00',
            'note' => fake()->sentence(),
            'fiscal_year' => 2026,
            'created_by' => User::factory(),
        ];
    }

    /**
     * Penuntasan Tipe A (bawaan), untuk pemakaian eksplisit.
     */
    public function typeA(): static
    {
        return $this->state(fn (): array => [
            'type' => ChildItemType::A,
            'asset_child_item_id' => AssetChildItem::factory()->typeA(),
            'from_status_id' => null,
            'to_status_id' => null,
            'source_type' => null,
        ]);
    }

    /**
     * Perubahan status Tipe B.
     */
    public function typeB(): static
    {
        return $this->state(fn (): array => [
            'type' => ChildItemType::B,
            'asset_child_item_id' => AssetChildItem::factory()->typeB(),
            'period_due_date' => null,
            'paid_date' => null,
            'next_due_date' => null,
            'cost' => null,
            'from_status_id' => fn (): string => MasterStatus::factory()->create()->id,
            'to_status_id' => fn (): string => MasterStatus::factory()->create()->id,
            'source_type' => AssetStatusChangeSource::Manual,
            'source_id' => null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function itemOf(array $attributes): AssetChildItem
    {
        return AssetChildItem::query()->withoutGlobalScopes()->whereKey($attributes['asset_child_item_id'])->firstOrFail();
    }
}
