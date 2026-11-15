<?php

namespace Database\Factories;

use App\Models\FollowUpItem;
use App\Models\VendorStatusProposal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Data uji Tindak Lanjut, TIDAK lewat pemutus usulan (`VendorProposalDecider`): dibuat TERBUKA di tenant milik usulannya, dengan
 * usulan yang sudah disetujui (hook `creating` mensyaratkan usulan sudah diputuskan; pakai `proposal` untuk usulan ditolak).
 *
 * @extends Factory<FollowUpItem>
 */
class FollowUpItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $fromProposal = fn (array $attributes, string $column): string => VendorStatusProposal::query()
            ->withoutGlobalScopes()->whereKey($attributes['vendor_status_proposal_id'])->valueOrFail($column);

        return [
            'vendor_status_proposal_id' => VendorStatusProposal::factory()->decided(),
            'tenant_id' => fn (array $attributes): string => $fromProposal($attributes, 'tenant_id'),
            'asset_id' => fn (array $attributes): string => $fromProposal($attributes, 'asset_id'),
        ];
    }
}
