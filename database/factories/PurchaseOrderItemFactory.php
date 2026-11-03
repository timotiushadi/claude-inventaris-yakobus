<?php

namespace Database\Factories;

use App\Models\Asset;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Data uji baris PO, TIDAK lewat penulis (`PurchaseOrderWriter`). Baris dibuat di tenant milik PO-nya dengan
 * `active_asset_id` null (klaim hanya lewat `PurchaseOrderLifecycle`; factory ini tidak pernah mengklaim aset).
 * Aset bawaan: aset baru di tenant PO.
 *
 * @extends Factory<PurchaseOrderItem>
 */
class PurchaseOrderItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'purchase_order_id' => PurchaseOrder::factory(),
            'tenant_id' => fn (array $attributes): string => PurchaseOrder::query()
                ->withoutGlobalScopes()->whereKey($attributes['purchase_order_id'])->valueOrFail('tenant_id'),
            'asset_id' => fn (array $attributes): string => Asset::factory()->create(['tenant_id' => $attributes['tenant_id']])->id,
            'unit_price' => '1500000.00',
            'quantity' => 1,
            'total_price' => '1500000.00',
            'note' => null,
            'active_asset_id' => null,
        ];
    }
}
