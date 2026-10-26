<?php

namespace Database\Factories;

use App\Models\Asset;
use App\Models\AssetMaintenance;
use App\Models\User;
use App\Models\WorkType;
use App\Support\Maintenance\MaintenanceRecorder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Catatan pemeliharaan di tenant milik asetnya. Baris dibuat langsung, tanpa lewat
 * {@see MaintenanceRecorder}; test yang menguji penulis memakai
 * kelasnya, bukan pabrik ini. Jenis Pekerjaan ikut tenant aset.
 *
 * @extends Factory<AssetMaintenance>
 */
class AssetMaintenanceFactory extends Factory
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
            'master_work_type_id' => fn (array $attributes): string => WorkType::factory()->create([
                'tenant_id' => $attributes['tenant_id'],
            ])->id,
            'maintenance_date' => '2026-10-20',
            'cost' => null,
            'condition_note' => null,
            'photo_before_path' => null,
            'photo_after_path' => null,
            'created_by' => User::factory(),
        ];
    }
}
