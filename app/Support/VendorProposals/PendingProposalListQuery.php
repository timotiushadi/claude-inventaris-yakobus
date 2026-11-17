<?php

namespace App\Support\VendorProposals;

use App\Models\VendorStatusProposal;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Kueri daftar BACA-SAJA usulan status vendor yang menunggu lintas PO di tenant aktif (IA 7.5, Q-E1 = B, checkpoint 6.10a; layar di
 * 6.10b). Satu-satunya sumber himpunan dan urutan: scope `VendorStatusProposalBuilder::pendingInTenant()` (tanpa kunci, K18/K22).
 * Eager load berdaftar kolom TANPA `active_purchase_order_id`; Setujui/Tolak tetap hanya di tab Usulan Status Detail PO.
 */
class PendingProposalListQuery
{
    public const PER_PAGE = 25;

    /**
     * @return LengthAwarePaginator<int, VendorStatusProposal>
     */
    public function paginate(int $page = 1): LengthAwarePaginator
    {
        return VendorStatusProposal::query()
            ->pendingInTenant()
            ->with([
                'asset:id,tenant_id,asset_number,master_item_id,master_status_id',
                'asset.item:id,name',
                'asset.status',
                'proposedStatus',
                'purchaseOrder:id,po_number',
                'workSession:id,spk_number',
            ])
            ->paginate(self::PER_PAGE, page: $page);
    }

    public function total(): int
    {
        return VendorStatusProposal::query()->pendingInTenant()->count();
    }
}
