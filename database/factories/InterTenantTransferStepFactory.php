<?php

namespace Database\Factories;

use App\Enums\InterTenantTransferStatus;
use App\Models\InterTenantTransfer;
use App\Models\InterTenantTransferStep;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Data uji, TIDAK lewat `InterTenantTransferLedger`: tidak mengubah status induk.
 * Tenant asal/tujuan disalin dari induknya (dibaca tanpa scope). Seperti pabrik
 * induknya, `create()` menuntut tenant aktif = tenant asal.
 *
 * @extends Factory<InterTenantTransferStep>
 */
class InterTenantTransferStepFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'inter_tenant_transfer_id' => InterTenantTransfer::factory(),
            'from_tenant_id' => fn (array $attributes): string => InterTenantTransfer::query()
                ->withoutGlobalScopes()->whereKey($attributes['inter_tenant_transfer_id'])->valueOrFail('from_tenant_id'),
            'to_tenant_id' => fn (array $attributes): string => InterTenantTransfer::query()
                ->withoutGlobalScopes()->whereKey($attributes['inter_tenant_transfer_id'])->valueOrFail('to_tenant_id'),
            'step' => InterTenantTransferStatus::Berjalan,
            'actor_id' => User::factory(),
            'occurred_at' => now(),
        ];
    }
}
