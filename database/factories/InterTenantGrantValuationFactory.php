<?php

namespace Database\Factories;

use App\Models\InterTenantGrantValuation;
use App\Models\InterTenantTransfer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Data uji potret nilai hibah, TIDAK lewat penulis resmi. Tenant asal/tujuan disalin dari
 * induknya (dibaca tanpa scope). Induk wajib diberikan (jenis Hibah); seperti pabrik Buku,
 * `create()` menuntut tenant aktif = tenant asal.
 *
 * @extends Factory<InterTenantGrantValuation>
 */
class InterTenantGrantValuationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'inter_tenant_transfer_id' => InterTenantTransfer::factory()->grant(),
            'from_tenant_id' => fn (array $attributes): string => InterTenantTransfer::query()
                ->withoutGlobalScopes()->whereKey($attributes['inter_tenant_transfer_id'])->valueOrFail('from_tenant_id'),
            'to_tenant_id' => fn (array $attributes): string => InterTenantTransfer::query()
                ->withoutGlobalScopes()->whereKey($attributes['inter_tenant_transfer_id'])->valueOrFail('to_tenant_id'),
            'purchase_price' => '10000000.00',
            'other_costs' => '500000.00',
            'acquisition_value' => '10500000.00',
            'acquired_day' => 15,
            'acquired_month' => 3,
            'acquired_year' => 2022,
            'useful_life_years' => 8,
            'tax_group' => 'II',
            'book_value_accounting' => '7000000.00',
            'book_value_tax' => '6500000.00',
        ];
    }
}
