<?php

namespace Database\Factories;

use App\Enums\InterTenantTransferStatus;
use App\Enums\InterTenantTransferType;
use App\Models\Asset;
use App\Models\InterTenantTransfer;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Data uji, TIDAK lewat `InterTenantTransferLedger`: tanpa langkah, tanpa penghitung,
 * tanpa peminjaman. Bawaan: catatan Pinjam berstatus Berjalan dari tenant baru ke
 * tenant baru lain, dengan aset di tenant asal. Event `creating` tetap menuntut
 * `from_tenant_id` sama dengan tenant aktif, jadi test menetapkan tenant aktif ke
 * tenant asal sebelum `create()` (atau memakai `TenantContext::runWithout()` untuk
 * menyusun data banyak tenant). Test penomoran dan langkah memakai Ledger, bukan
 * pabrik ini.
 *
 * @extends Factory<InterTenantTransfer>
 */
class InterTenantTransferFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'transfer_number' => fn (array $attributes): string => sprintf(
                '%s-BP-2026-%04d',
                Tenant::query()->whereKey($attributes['from_tenant_id'])->valueOrFail('code'),
                fake()->unique()->numberBetween(1, 9999),
            ),
            'type' => InterTenantTransferType::Pinjam,
            'status' => InterTenantTransferStatus::Berjalan,
            'from_tenant_id' => Tenant::factory(),
            'to_tenant_id' => Tenant::factory(),
            'from_asset_id' => fn (array $attributes): string => Asset::factory()->create([
                'tenant_id' => $attributes['from_tenant_id'],
            ])->id,
            'to_asset_id' => null,
            'to_draft_id' => null,
            'asset_loan_id' => null,
            'from_asset_number' => fn (array $attributes): string => Asset::query()
                ->withoutGlobalScopes()->whereKey($attributes['from_asset_id'])->valueOrFail('asset_number'),
            'to_asset_number' => null,
            'from_room_text' => '30-10 · Ruang Uji',
            'to_room_text' => null,
            'item_description' => fake()->words(2, true),
            'note' => null,
            'created_by' => User::factory(),
            'backfilled_at' => null,
        ];
    }
}
