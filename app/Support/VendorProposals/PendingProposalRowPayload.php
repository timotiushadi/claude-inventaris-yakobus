<?php

namespace App\Support\VendorProposals;

use App\Models\VendorStatusProposal;
use App\Support\Assets\StatusBadgePayload;

/**
 * SATU-SATUNYA pembangun baris daftar usulan menunggu (IA 7.5, Q-E1 = B, checkpoint 6.10a): daftar putih literal, baca-saja. TANPA
 * `vendor_note`, `decision_note`, foto, `tenant_id`, `pending_asset_id`, id pengguna, dan tombol keputusan (keputusan hanya di tab
 * Usulan Status Detail PO). Memerlukan relasi yang dimuat {@see PendingProposalListQuery::paginate()}.
 */
final class PendingProposalRowPayload
{
    /**
     * @return array<string, mixed>
     */
    public static function for(VendorStatusProposal $proposal): array
    {
        $asset = $proposal->asset;

        return [
            'id' => $proposal->id,
            'asset' => ['id' => $asset->id, 'asset_number' => $asset->asset_number, 'name' => $asset->item->name],
            'current_status' => StatusBadgePayload::for($asset->status),
            'proposed_status' => StatusBadgePayload::for($proposal->proposedStatus),
            'purchase_order' => ['id' => $proposal->purchaseOrder->id, 'po_number' => $proposal->purchaseOrder->po_number],
            'created_at' => $proposal->created_at->toIso8601String(),
            'session_label' => $proposal->workSession->spk_number,
        ];
    }
}
