<?php

namespace Database\Factories;

use App\Enums\AssetTransferKind;
use App\Models\Asset;
use App\Models\AssetTransfer;
use App\Models\Location;
use App\Models\TransferReason;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Baris riwayat pemindahan permanen di tenant milik asetnya, dari lokasi aset
 * saat ini ke Ruangan baru di tenant yang sama. Baris dibuat langsung, TANPA
 * memindahkan aset atau mengubah `assets.location_id`; test yang menguji
 * pemindahan sungguhan memakai `AssetMover`, bukan pabrik ini.
 *
 * @extends Factory<AssetTransfer>
 */
class AssetTransferFactory extends Factory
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
            'from_location_id' => fn (array $attributes): string => Asset::query()
                ->withoutGlobalScopes()->whereKey($attributes['asset_id'])->valueOrFail('location_id'),
            'to_location_id' => fn (array $attributes): string => Location::factory()->room(
                Location::factory()->create(['tenant_id' => $attributes['tenant_id']])
            )->create()->id,
            'master_transfer_reason_id' => fn (array $attributes): string => TransferReason::factory()->create([
                'tenant_id' => $attributes['tenant_id'],
            ])->id,
            'kind' => AssetTransferKind::Permanen,
            'transfer_batch_id' => null,
            'during_audit_period' => false,
            'stock_opname_period_id' => null,
            'is_cancellation' => false,
            'cancels_transfer_id' => null,
            'created_by' => User::factory(),
        ];
    }
}
