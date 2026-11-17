<?php

namespace App\Support\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderStatusEvent;
use App\Models\User;
use App\Support\Authorization\AbilityResolver;
use App\Support\VendorProposals\StatusProposalScreenPayload;
use App\Support\WorkSessions\WorkSessionScreenPayload;
use Carbon\CarbonInterface;

/**
 * Payload Detail PO (SCR-G06), checkpoint 6.5b dan 6.6b: daftar putih literal. TANPA `offer_path` dan
 * `signed_scan_path` (hanya `has_offer`/`has_signed_scan`; unduh lewat rute dokumen), tenant, atau pelaku. Baris
 * diurutkan nomor aset di PHP (DA-6). Nilai lewat {@see PurchaseOrderRules::sumTotals()}. Syarat relasi (satu muatan,
 * tanpa N+1): `mitra`, `items.asset.item`, `items.asset.location`, dan `statusEvents` yang disaring tujuan
 * Terbit/Dibatalkan.
 *
 * `can.update_draft` = berwenang (Policy `updateDraft`) DAN status Draft; bagi yang berwenang pada PO bukan Draft,
 * `update_draft_blocked_reason` berisi teks `not_draft` (tombol nonaktif beralasan). Tab Pembayaran hanya bagi
 * pemegang `po.payment.view` (DA-2).
 *
 * 6.6b: `can.issue` = Policy `issue` DAN peta status mengizinkan Terbit; `can.cancel` = Policy `cancel` DAN peta
 * mengizinkan Dibatalkan (peta dibaca dari {@see PurchaseOrderStatus::allowedNext()}, tidak ditulis ulang); `can.print`
 * dan `can.view_documents` = Policy. `issue_blocked_reason` ({@see PurchaseOrderIssueHint}) dan `issue_limits` HANYA
 * bagi yang `can.issue` (selain itu null, tanpa kueri). `cancellation` = alasan dan waktu batal TANPA pelaku (Q10).
 *
 * 6.7c: bagian Sesi Kerja (`can.manage_work_sessions`, tab `work_sessions`, `work_sessions`, `open_work_session`,
 * `open_blocked_reason`) dibangun {@see WorkSessionScreenPayload}; wewenangnya dijelaskan di sana.
 *
 * 6.9b-2: bagian Usulan Status (tab `status_proposals` hanya bagi `viewStatusProposals`, `can.view_status_proposals`, `status_proposals`,
 * `pending_proposal_count`) dibangun {@see StatusProposalScreenPayload}.
 */
class PurchaseOrderDetailPayload
{
    public function __construct(
        protected AbilityResolver $abilities,
        protected PurchaseOrderIssueHint $issueHint,
        protected WorkSessionScreenPayload $workSessions,
        protected StatusProposalScreenPayload $statusProposals,
    ) {}

    /**
     * @param  CarbonInterface  $now  "sekarang" yang dibekukan SEKALI oleh controller (batas waktu sesi kerja)
     * @return array<string, mixed> kunci: `purchase_order`, `items`, `tabs`, `can`, `update_draft_blocked_reason`, `issue_blocked_reason`, `issue_limits`, `cancellation`, `work_sessions`, `open_work_session`, `open_blocked_reason`
     */
    public function for(User $user, PurchaseOrder $order, CarbonInterface $now): array
    {
        $isDraft = $order->status === PurchaseOrderStatus::Draft;
        $entitled = $user->can('updateDraft', $order);
        $canIssue = $user->can('issue', $order) && $order->status->canTransitionTo(PurchaseOrderStatus::Terbit);
        $canCancel = $this->canCancel($user, $order);
        $issuedEvent = $this->eventTo($order, PurchaseOrderStatus::Terbit);
        $cancelledEvent = $this->eventTo($order, PurchaseOrderStatus::Dibatalkan);
        $sessions = $this->workSessions->for($user, $order, $now, $canCancel);
        $proposals = $this->statusProposals->for($user, $order, $canCancel);
        $items = $order->items
            ->sortBy(fn (PurchaseOrderItem $item): string => $item->asset->asset_number, SORT_STRING)
            ->map(fn (PurchaseOrderItem $item): array => [
                'asset' => [
                    'id' => $item->asset->id,
                    'asset_number' => $item->asset->asset_number,
                    'name' => $item->asset->item->name,
                    'room' => "{$item->asset->location->room_number} · {$item->asset->location->name}",
                ],
                'unit_price' => $item->unit_price,
                'quantity' => $item->quantity,
                'total_price' => $item->total_price,
                'note' => $item->note,
            ])
            ->values()->all();

        return [
            'purchase_order' => [
                'id' => $order->id,
                'po_number' => $order->po_number,
                'po_type' => $order->po_type->value,
                'status' => $order->status->value,
                'revision' => $order->revision,
                'mitra' => ['name' => $order->mitra->name],
                'subject' => $order->subject,
                'planned_start_date' => $order->planned_start_date?->toDateString(),
                'planned_end_date' => $order->planned_end_date?->toDateString(),
                'problem_description' => $order->problem_description,
                'note' => $order->note,
                'has_offer' => $order->offer_path !== null,
                'has_signed_scan' => $order->signed_scan_path !== null,
                'issued_at' => $issuedEvent?->created_at->toIso8601String(),
                'total_value' => PurchaseOrderRules::sumTotals($order->items->pluck('total_price')->all()),
                'created_at' => $order->created_at?->toIso8601String(),
            ],
            'items' => $items,
            // Lima tab (DA-2); Pembayaran hanya bagi `po.payment.view`. Isi tab selain Daftar Aset = placeholder.
            // Tab Sesi Kerja hanya bagi pemegang kapabilitas sesi (6.7c, keputusan pemilik: Admin tidak).
            'tabs' => [
                'assets',
                ...($sessions['can_manage'] ? ['work_sessions'] : []),
                ...($proposals['can_view'] ? ['status_proposals'] : []),
                'documents',
                ...($this->abilities->has($user, 'po.payment.view') ? ['payments'] : []),
            ],
            'can' => [
                'update_draft' => $entitled && $isDraft,
                'view_asset' => $this->abilities->has($user, 'asset.view'),
                'issue' => $canIssue,
                'cancel' => $canCancel,
                'print' => $user->can('print', $order),
                'view_documents' => $user->can('viewDocuments', $order),
                'manage_work_sessions' => $sessions['can_manage'],
                'view_status_proposals' => $proposals['can_view'],
            ],
            'update_draft_blocked_reason' => $entitled && ! $isDraft ? __('ui.purchase_order.flash.not_draft') : null,
            // Petunjuk dan batas unggah hanya bagi yang dapat menerbitkan: selain itu tanpa kueri `asset_loans`/Buku.
            'issue_blocked_reason' => $canIssue ? $this->issueHint->firstBlocker($order) : null,
            'issue_limits' => $canIssue ? [
                'max_kb' => (int) config('inventory.purchase_order_signed.max_kb'),
                'extensions' => array_values((array) config('inventory.purchase_order_signed.extensions')),
            ] : null,
            'cancellation' => $cancelledEvent === null ? null : [
                'reason' => $cancelledEvent->note,
                'cancelled_at' => $cancelledEvent->created_at->toIso8601String(),
            ],
            'work_sessions' => $sessions['work_sessions'],
            'open_work_session' => $sessions['open_work_session'],
            'open_blocked_reason' => $sessions['open_blocked_reason'],
            'status_proposals' => $proposals['status_proposals'],
            'pending_proposal_count' => $proposals['pending_proposal_count'],
        ];
    }

    /**
     * Tulis penutupan `otomatis` sesi kerja yang sudah lewat batas SEBELUM bacaan lain (6.7c, G-321): dipanggil controller
     * dengan `$now` yang sama dengan {@see self::for()}. Wewenang dan penanganan kegagalan: {@see WorkSessionScreenPayload::closeExpired()}.
     */
    public function closeExpiredSessions(User $user, PurchaseOrder $order, CarbonInterface $now): void
    {
        $this->workSessions->closeExpired($user, $order, $now, $this->canCancel($user, $order));
    }

    /**
     * `can.cancel`: Policy `cancel` DAN peta status mengizinkan Dibatalkan. SATU tempat aturan ini (payload dan penutupan otomatis).
     */
    protected function canCancel(User $user, PurchaseOrder $order): bool
    {
        return $user->can('cancel', $order) && $order->status->canTransitionTo(PurchaseOrderStatus::Dibatalkan);
    }

    /**
     * Event transisi bertujuan status itu dari `statusEvents` yang sudah dimuat (tanpa kueri tambahan).
     */
    protected function eventTo(PurchaseOrder $order, PurchaseOrderStatus $status): ?PurchaseOrderStatusEvent
    {
        return $order->statusEvents->first(fn (PurchaseOrderStatusEvent $event): bool => $event->to_status === $status);
    }
}
