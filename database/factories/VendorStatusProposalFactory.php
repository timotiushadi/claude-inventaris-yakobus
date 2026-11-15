<?php

namespace Database\Factories;

use App\Enums\VendorStatusProposalDecision;
use App\Models\Asset;
use App\Models\MasterStatus;
use App\Models\User;
use App\Models\VendorStatusProposal;
use App\Models\VendorWorkItem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Data uji usulan status vendor, TIDAK lewat penulis (`VendorWorkRecorder::propose()`): tidak memeriksa sesi, kuota, atau
 * status aset. Dibuat MENUNGGU di tenant milik baris kerjanya, oleh sesi pelaku Mulai, dengan `from_status_id` = status aset
 * saat ini dan status usulan baru. State {@see self::decided()} memutuskan lewat `unlocking()` (tanpa mengubah aset).
 *
 * @extends Factory<VendorStatusProposal>
 */
class VendorStatusProposalFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $fromItem = fn (array $attributes, string $column): string => VendorWorkItem::query()
            ->withoutGlobalScopes()->whereKey($attributes['vendor_work_item_id'])->valueOrFail($column);

        return [
            'vendor_work_item_id' => VendorWorkItem::factory(),
            'tenant_id' => fn (array $attributes): string => $fromItem($attributes, 'tenant_id'),
            'purchase_order_id' => fn (array $attributes): string => $fromItem($attributes, 'purchase_order_id'),
            'purchase_order_item_id' => fn (array $attributes): string => $fromItem($attributes, 'purchase_order_item_id'),
            'asset_id' => fn (array $attributes): string => $fromItem($attributes, 'asset_id'),
            'work_session_id' => fn (array $attributes): string => $fromItem($attributes, 'started_work_session_id'),
            'from_status_id' => fn (array $attributes): string => Asset::query()
                ->withoutGlobalScopes()->whereKey($attributes['asset_id'])->valueOrFail('master_status_id'),
            'proposed_status_id' => fn (): string => MasterStatus::factory()->create()->id,
            'vendor_note' => null,
        ];
    }

    /**
     * Usulan yang sudah diputuskan: kolom keputusan diisi lewat `unlocking()` sesudah dibuat, slot dikosongkan.
     */
    public function decided(VendorStatusProposalDecision $decision = VendorStatusProposalDecision::Disetujui, ?User $by = null, string $note = 'Catatan keputusan uji', ?CarbonImmutable $at = null): static
    {
        return $this->afterCreating(function (VendorStatusProposal $proposal) use ($decision, $by, $note, $at): void {
            VendorStatusProposal::unlocking(VendorStatusProposal::GUARDED_COLUMNS, function () use ($proposal, $decision, $by, $note, $at): void {
                $proposal->forceFill([
                    'decision' => $decision,
                    'pending_asset_id' => null,
                    'decided_by' => ($by ?? User::factory()->create())->id,
                    'decided_at' => $at ?? CarbonImmutable::now('UTC'),
                    'decision_note' => $note,
                ])->save();
            });
        });
    }
}
