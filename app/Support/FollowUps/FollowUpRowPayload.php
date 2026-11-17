<?php

namespace App\Support\FollowUps;

use App\Enums\FollowUpStatus;
use App\Enums\VendorProposalAutoRejection;
use App\Enums\VendorStatusProposalDecision;
use App\Models\FollowUpItem;
use App\Support\Assets\StatusBadgePayload;
use Carbon\CarbonImmutable;

/**
 * SATU-SATUNYA pembangun baris Daftar Tindak Lanjut untuk klien (SCR-G11, checkpoint 6.10a, DA-6.10-11): daftar putih literal. Asal baris
 * DITURUNKAN dari `proposal.decision` (DA-6.9-6), umur hanya dari {@see FollowUpAge}. Memerlukan relasi yang dimuat
 * {@see FollowUpListQuery::paginate()}; aset dimuat TANPA `active_purchase_order_id`, jadi payload DILARANG memanggil petunjuk "PO aktif".
 * TANPA: `tenant_id`, id usulan, `closed_by`, `decided_by` (id), `pending_asset_id`, `work_session_id`, `purchase_order_item_id`,
 * `vendor_work_item_id`, foto, catatan pengerjaan vendor, `token_hash`, `ip_hash`. Pada penolakan otomatis `decided_by_name` = pembatal
 * PO dan `decision_note` = alasan pembatalan (6.9b-1).
 */
final class FollowUpRowPayload
{
    /**
     * @return array<string, mixed>
     */
    public static function for(FollowUpItem $item, CarbonImmutable $todayWib, bool $canClose): array
    {
        $proposal = $item->proposal;
        $asset = $item->asset;
        $auto = $proposal->auto_rejection;
        $open = $item->status === FollowUpStatus::Terbuka;

        return [
            'id' => $item->id,
            'status' => $item->status->value,
            'origin' => $proposal->decision === VendorStatusProposalDecision::Disetujui ? 'disetujui' : 'ditolak',
            'auto_rejection' => $auto instanceof VendorProposalAutoRejection ? $auto->value : null,
            'created_at' => $item->created_at->toIso8601String(),
            'age_days' => FollowUpAge::days($item, $todayWib),
            'asset' => ['id' => $asset->id, 'asset_number' => $asset->asset_number, 'name' => $asset->item->name],
            'current_status' => StatusBadgePayload::for($asset->status),
            'proposal' => [
                'status_at_proposal' => StatusBadgePayload::for($proposal->fromStatus),
                'proposed_status' => StatusBadgePayload::for($proposal->proposedStatus),
                'vendor_note' => $proposal->vendor_note,
                'decision_note' => $proposal->decision_note,
                'decided_by_name' => $proposal->decider?->name,
                'decided_at' => $proposal->decided_at?->toIso8601String(),
            ],
            'purchase_order' => ['id' => $proposal->purchaseOrder->id, 'po_number' => $proposal->purchaseOrder->po_number],
            'closed_by_name' => $item->closer?->name,
            'closed_at' => $item->closed_at?->toIso8601String(),
            'closed_note' => $item->closed_note,
            'can' => ['close' => $canClose && $open],
        ];
    }
}
