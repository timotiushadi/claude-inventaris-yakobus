<?php

namespace Database\Factories;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderStatusEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Data uji jejak status PO (event pertama null -> draft), TIDAK lewat penulis. Dibuat di tenant milik PO-nya.
 *
 * @extends Factory<PurchaseOrderStatusEvent>
 */
class PurchaseOrderStatusEventFactory extends Factory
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
            'from_status' => null,
            'to_status' => PurchaseOrderStatus::Draft,
            'note' => null,
            'actor_user_id' => User::factory(),
            'work_session_id' => null,
        ];
    }
}
