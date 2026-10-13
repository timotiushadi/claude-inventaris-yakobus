<?php

namespace App\Support\Transfers;

use App\Enums\InterTenantTransferStatus;
use App\Models\InterTenantGrantValuation;
use App\Models\InterTenantTransfer;
use App\Models\InterTenantTransferStep;
use App\Models\Tenant;
use App\Models\User;

/**
 * Payload SCR-F12 (Cetak & Unggah BA Hibah) dan halaman cetaknya, SISI ASAL saja (checkpoint 5.6a,
 * ADR-0012 butir 5, G-173). Array LITERAL (daftar putih), tanpa `toArray()` model. Sisi tujuan tidak
 * punya rute dan tidak pernah memakai kelas ini: BA, berkas, alasan batal, ruangan asal, dan nama
 * pelaku tidak boleh sampai ke tujuan. `document_path` tidak pernah dikirim; berkas hanya lewat rute
 * `grants.document.file` yang dijaga Policy.
 */
class GrantDetailPayload
{
    /**
     * Tiga kolom tanda tangan BA Hibah (BR-154): Inventaris dan Sie Sarpras tenant asal + Romo Kepala
     * Paroki; tenant tujuan BUKAN penandatangan. Teks dari `lang/id/ui.php`.
     *
     * @return array<int, array{key: string, label: string}>
     */
    public function signers(): array
    {
        return array_map(
            fn (string $key): array => ['key' => $key, 'label' => __("ui.inter_tenant_grant.signers.{$key}")],
            ['inventory', 'sarpras', 'parish_priest'],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function for(InterTenantTransfer $transfer): array
    {
        $transfer->loadMissing(['steps', 'valuation']);
        $target = Tenant::withTrashed()->find($transfer->to_tenant_id);
        $actorNames = User::query()->whereIn('id', $transfer->steps->pluck('actor_id')->unique()->all())->pluck('name', 'id');

        return [
            'id' => $transfer->id,
            'transfer_number' => $transfer->transfer_number,
            'status' => $transfer->status->value,
            'awaiting_ba' => $transfer->status === InterTenantTransferStatus::Diajukan,
            'ba_status' => $transfer->ba_status?->value,
            'ba_number' => $transfer->ba_number,
            'has_document' => $transfer->document_path !== null,
            'cancel_reason' => $transfer->cancel_reason,
            'asset_number' => $transfer->from_asset_number,
            'item_description' => $transfer->item_description,
            'from_room_text' => $transfer->from_room_text,
            'to_asset_number' => $transfer->to_asset_number,
            'target' => ['code' => $target?->code, 'name' => $target?->name],
            'asset_href' => route('assets.show', $transfer->from_asset_id, absolute: false),
            'steps' => $transfer->steps->map(fn (InterTenantTransferStep $step): array => [
                'step' => $step->step->value,
                'occurred_at' => $step->occurred_at->toIso8601String(),
                'actor' => $actorNames[$step->actor_id] ?? null,
            ])->values()->all(),
            'valuation' => $transfer->valuation === null ? null : $this->valuation($transfer->valuation),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function valuation(InterTenantGrantValuation $valuation): array
    {
        return [
            'purchase_price' => $valuation->purchase_price,
            'other_costs' => $valuation->other_costs,
            'acquisition_value' => $valuation->acquisition_value,
            'acquired_day' => $valuation->acquired_day,
            'acquired_month' => $valuation->acquired_month,
            'acquired_year' => $valuation->acquired_year,
            'useful_life_years' => $valuation->useful_life_years,
            'tax_group' => $valuation->tax_group,
            'book_value_accounting' => $valuation->book_value_accounting,
            'book_value_tax' => $valuation->book_value_tax,
        ];
    }
}
