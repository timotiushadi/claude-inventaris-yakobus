<?php

namespace Database\Factories;

use App\Enums\PurchaseOrderType;
use App\Models\PoNumberCounter;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Data uji penghitung nomor PO; tidak menerbitkan nomor (itu tugas `PoNumberIssuer`). Bawaan: tenant baru,
 * Rutin, 2026, `last_number` 0.
 *
 * @extends Factory<PoNumberCounter>
 */
class PoNumberCounterFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'po_type' => PurchaseOrderType::Rutin,
            'year' => 2026,
            'last_number' => 0,
        ];
    }
}
