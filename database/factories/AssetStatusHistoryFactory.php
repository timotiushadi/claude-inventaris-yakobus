<?php

namespace Database\Factories;

use App\Enums\AssetStatusChangeSource;
use App\Models\Asset;
use App\Models\AssetStatusHistory;
use App\Models\MasterStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Baris riwayat status manual di tenant milik asetnya. Baris dibuat langsung,
 * tanpa memperbarui `assets.master_status_id`; test yang menguji perubahan
 * status sungguhan memakai `AssetStatusChanger`, bukan pabrik ini.
 *
 * @extends Factory<AssetStatusHistory>
 */
class AssetStatusHistoryFactory extends Factory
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
            'from_status_id' => fn (): string => MasterStatus::factory()->create()->id,
            'to_status_id' => fn (): string => MasterStatus::factory()->create()->id,
            'source_type' => AssetStatusChangeSource::Manual,
            'source_id' => null,
            'note' => fake()->sentence(),
            'fiscal_year' => 2026,
            'changed_by' => User::factory(),
        ];
    }
}
