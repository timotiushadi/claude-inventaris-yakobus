<?php

namespace App\Support\VendorProposals;

use App\Enums\VendorProposalAutoRejection;
use App\Enums\VendorStatusProposalDecision;
use App\Enums\VendorWorkPhotoKind;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\VendorStatusProposal;
use App\Models\VendorWorkPhoto;
use App\Support\Assets\StatusBadgePayload;
use Illuminate\Support\Collection;

/**
 * Bagian "Usulan Status" Detail PO (SCR-G10 sisi server; checkpoint 6.9b-2, ADR-0013 butir 14-19, C7). HANYA membaca: tanpa kunci
 * apa pun dan tanpa transaksi (bacaan biasa; K16/K18). Kuerinya konstan terhadap jumlah usulan: usulan PO dengan relasi
 * berdaftar kolom, SATU kueri foto `whereIn`, dan satu `count`.
 *
 *  - `status_proposals` (daftar atau null) dan `can_view` hanya bagi pemegang Policy `viewStatusProposals`; bagi yang lain NOL kueri
 *    pada `vendor_status_proposals`;
 *  - `pending_proposal_count` (angka untuk dialog Batalkan, Q-B3) bagi pemegang `viewStatusProposals` ATAU yang `canCancel`, hanya
 *    lewat `VendorStatusProposalBuilder::pendingForOrder()`; selain itu null tanpa kueri;
 *  - kolom `active_purchase_order_id` aset WAJIB ikut daftar kolom `with('asset:...')`: tanpa itu
 *    {@see VendorProposalDecider::approveBlockingReason()} diam-diam menjawab `po_not_active` (dijaga S13c).
 * Baris diurutkan di PHP: menunggu dulu, lalu `created_at` menurun, lalu `id` menurun. TANPA `tenant_id`, `token_hash`, `ip_hash`,
 * `pending_asset_id`, `purchase_order_item_id`, `vendor_work_item_id`, dan id pengguna.
 */
class StatusProposalScreenPayload
{
    /**
     * @return array{can_view: bool, status_proposals: array<int, array<string, mixed>>|null, pending_proposal_count: int|null}
     */
    public function for(User $user, PurchaseOrder $order, bool $canCancel): array
    {
        $canView = $user->can('viewStatusProposals', $order);
        $canDecide = $user->can('decideStatusProposal', $order);
        $count = $canView || $canCancel
            ? VendorStatusProposal::query()->pendingForOrder((string) $order->getKey())->count()
            : null;

        return [
            'can_view' => $canView,
            'status_proposals' => $canView ? $this->rows($order, $canDecide) : null,
            'pending_proposal_count' => $count,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function rows(PurchaseOrder $order, bool $canDecide): array
    {
        $proposals = $order->statusProposals()->with([
            'asset:id,asset_number,master_item_id,master_status_id,active_purchase_order_id',
            'asset.item:id,name',
            'asset.status',
            'fromStatus',
            'proposedStatus',
            'decider:id,name',
            'workSession:id,spk_number',
            'workItem:id,work_note,is_unrepairable,urgent_note',
        ])->get();

        if ($proposals->isEmpty()) {
            return [];
        }

        /** @var Collection<string, Collection<int, VendorWorkPhoto>> $photos */
        $photos = VendorWorkPhoto::query()
            ->whereIn('vendor_work_item_id', $proposals->pluck('vendor_work_item_id')->unique()->all())
            ->orderBy('id')
            ->get(['id', 'vendor_work_item_id', 'kind'])
            ->groupBy('vendor_work_item_id');

        return $proposals
            ->sort(fn (VendorStatusProposal $a, VendorStatusProposal $b): int => $this->order($a) <=> $this->order($b)
                ?: strcmp($b->created_at->format('Y-m-d H:i:s.u'), $a->created_at->format('Y-m-d H:i:s.u'))
                ?: strcmp((string) $b->id, (string) $a->id))
            ->map(fn (VendorStatusProposal $proposal): array => $this->row($order, $proposal, $photos->get($proposal->vendor_work_item_id, collect()), $canDecide))
            ->values()->all();
    }

    private function order(VendorStatusProposal $proposal): int
    {
        return $proposal->decision === VendorStatusProposalDecision::Menunggu ? 0 : 1;
    }

    /**
     * @param  Collection<int, VendorWorkPhoto>  $photos
     * @return array<string, mixed>
     */
    private function row(PurchaseOrder $order, VendorStatusProposal $proposal, Collection $photos, bool $canDecide): array
    {
        $pending = $proposal->decision === VendorStatusProposalDecision::Menunggu;
        $asset = $proposal->asset;
        $reason = $pending
            ? VendorProposalDecider::approveBlockingReason($proposal, $asset, $asset->status, $proposal->proposedStatus)
            : null;
        $url = fn (VendorWorkPhoto $photo): array => [
            'id' => $photo->id,
            'url' => route('purchase-orders.vendor-photos.show', ['purchaseOrder' => $order->getKey(), 'photo' => $photo->id], absolute: false),
        ];
        $auto = $proposal->auto_rejection;

        return [
            'id' => $proposal->id,
            'asset' => ['id' => $asset->id, 'asset_number' => $asset->asset_number, 'name' => $asset->item->name],
            'status_at_proposal' => StatusBadgePayload::for($proposal->fromStatus),
            'current_status' => StatusBadgePayload::for($asset->status),
            'proposed_status' => StatusBadgePayload::for($proposal->proposedStatus),
            'vendor_note' => $proposal->vendor_note,
            'work' => [
                'work_note' => $proposal->workItem->work_note,
                'is_unrepairable' => (bool) $proposal->workItem->is_unrepairable,
                'urgent_note' => $proposal->workItem->urgent_note,
            ],
            'photos' => [
                'before' => $photos->where('kind', VendorWorkPhotoKind::Before)->map($url)->values()->all(),
                'after' => $photos->where('kind', VendorWorkPhotoKind::After)->map($url)->values()->all(),
            ],
            'session_label' => $proposal->workSession->spk_number,
            'created_at' => $proposal->created_at->toIso8601String(),
            'decision' => $proposal->decision->value,
            'auto_rejection' => $auto instanceof VendorProposalAutoRejection ? $auto->value : null,
            'decided_by_name' => $proposal->decider?->name,
            'decided_at' => $proposal->decided_at?->toIso8601String(),
            'decision_note' => $proposal->decision_note,
            'approve_blocked_reason' => $reason === null ? null : __('ui.status_proposal.flash.'.$reason),
            'can' => ['approve' => $canDecide && $pending && $reason === null, 'reject' => $canDecide && $pending],
        ];
    }
}
