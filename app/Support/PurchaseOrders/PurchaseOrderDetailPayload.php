<?php

namespace App\Support\PurchaseOrders;

use App\Contracts\PurchaseOrders\ClosingScheduleAdvancer;
use App\Enums\PurchaseOrderStatus;
use App\Exceptions\ClosingScheduleDataException;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderStatusEvent;
use App\Models\User;
use App\Support\Authorization\AbilityResolver;
use App\Support\PurchaseOrders\Payments\PurchaseOrderPaymentPayload;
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
 *
 * 6.11b: tab `crosscheck` + `crosscheck` + `complete_blocked_reason` dibangun {@see CrosscheckScreenPayload} (hanya bagi `viewCrosscheck`);
 * `can.complete` / `can.issue_confirmation` / `can.upload_confirmation` = Policy DAN keadaan (status Dalam Pengerjaan; Selesai belum
 * terbit; Selesai sudah terbit). `confirmation` = `{issued_at, me_name, has_scan}` TANPA jalur berkas (null sebelum
 * terbit); `confirmation_limits` batas unggah scan Konfirmasi hanya bagi `can.upload_confirmation`.
 *
 * 6.11e: `closing_schedules` (kotak "Perbarui jadwal aset PO ini" di dialog Unggah Konfirmasi) hanya bagi
 * `can.upload_confirmation`, selain itu null TANPA kueri jadwal atau baris kerja vendor. Keadaan tiap aset dari
 * {@see ClosingScheduleAdvancer::candidates()} (petunjuk tanpa kunci; penentu tetap penulis saat Tutup). Tanpa tenggat baru,
 * interval, atau id jadwal.
 */
class PurchaseOrderDetailPayload
{
    public function __construct(
        protected AbilityResolver $abilities,
        protected PurchaseOrderIssueHint $issueHint,
        protected WorkSessionScreenPayload $workSessions,
        protected StatusProposalScreenPayload $statusProposals,
        protected CrosscheckScreenPayload $crosscheck,
        protected PurchaseOrderPaymentPayload $paymentScreen,
        protected ClosingScheduleAdvancer $schedules,
    ) {}

    /**
     * @param  CarbonInterface  $now  "sekarang" yang dibekukan SEKALI oleh controller (batas waktu sesi kerja)
     * @return array<string, mixed> kunci: `purchase_order`, `items`, `tabs`, `can`, `update_draft_blocked_reason`, `issue_blocked_reason`, `issue_limits`, `cancellation`, `work_sessions`, `open_work_session`, `open_blocked_reason`, `closing_schedules`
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
        $crosscheck = $this->crosscheck->for($user, $order, $now);
        // 6.11d: blok Pembayaran hanya bagi pemegang `viewPayments`; selain itu null TANPA kueri tabel pembayaran.
        $payments = $this->paymentScreen->for($user, $order);
        $confirmationIssued = $order->confirmation_issued_at !== null;
        $canComplete = $user->can('complete', $order) && $order->status->canTransitionTo(PurchaseOrderStatus::Selesai);
        $canIssueConfirmation = $user->can('issueConfirmation', $order) && $order->status === PurchaseOrderStatus::Selesai && ! $confirmationIssued;
        $canUploadConfirmation = $user->can('uploadConfirmation', $order) && $order->status === PurchaseOrderStatus::Selesai && $confirmationIssued;
        // Angka usulan menunggu juga bagi yang dapat Tutup PO (dialog Unggah Konfirmasi memberi tahu penolakan otomatis, 6.11b).
        $proposals = $this->statusProposals->for($user, $order, $canCancel || $canUploadConfirmation);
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
                'has_confirmation_scan' => $order->confirmation_scan_path !== null,
                'issued_at' => $issuedEvent?->created_at->toIso8601String(),
                'total_value' => PurchaseOrderRules::sumTotals($order->items->pluck('total_price')->all()),
                'created_at' => $order->created_at?->toIso8601String(),
                // Status pembayaran (teks di header G06) hanya bagi pemegang `viewPayments`; kunci tidak ada bagi yang lain.
                ...($payments === null ? [] : ['payment_status' => $payments['status']]),
            ],
            'items' => $items,
            // Lima tab (DA-2); Pembayaran hanya bagi `po.payment.view`. Isi tab selain Daftar Aset = placeholder.
            // Tab Sesi Kerja hanya bagi pemegang kapabilitas sesi (6.7c, keputusan pemilik: Admin tidak).
            'tabs' => [
                'assets',
                ...($sessions['can_manage'] ? ['work_sessions'] : []),
                ...($proposals['can_view'] ? ['status_proposals'] : []),
                ...($crosscheck['can_view'] ? ['crosscheck'] : []),
                'documents',
                ...($payments !== null ? ['payments'] : []),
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
                'view_crosscheck' => $crosscheck['can_view'],
                'complete' => $canComplete,
                'issue_confirmation' => $canIssueConfirmation,
                'upload_confirmation' => $canUploadConfirmation,
                'print_confirmation' => $user->can('print', $order) && $confirmationIssued,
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
            'crosscheck' => $crosscheck['crosscheck'],
            'complete_blocked_reason' => $crosscheck['complete_blocked_reason'],
            'payments' => $payments,
            'confirmation' => $confirmationIssued ? [
                'issued_at' => $order->confirmation_issued_at->toIso8601String(),
                'me_name' => $order->confirmation_me_name,
                'has_scan' => $order->confirmation_scan_path !== null,
            ] : null,
            'confirmation_limits' => $canUploadConfirmation ? [
                'max_kb' => (int) config('inventory.purchase_order_signed.max_kb'),
                'extensions' => array_values((array) config('inventory.purchase_order_signed.extensions')),
            ] : null,
            'closing_schedules' => $canUploadConfirmation ? $this->closingSchedules($order) : null,
        ];
    }

    /**
     * Baris `closing_schedules` urut nomor aset (sama dengan `items`). Data rusak ({@see ClosingScheduleDataException}, mis. aset
     * tanpa baris kerja selesai) tidak boleh membuat Detail PO 500: dilaporkan, hasilnya null (kotak tidak ditawarkan). Penulis
     * saat Tutup tetap gagal keras; pengecualian lain tetap galat.
     *
     * @return array{items: list<array{asset_id: string, asset_number: string, name: string, next_due_at: string|null, outcome: string, skip_reason: string|null}>, advance_count: int}|null
     */
    protected function closingSchedules(PurchaseOrder $order): ?array
    {
        try {
            $candidates = $this->schedules->candidates($order, $order->items->map(fn (PurchaseOrderItem $item) => $item->asset)->all());
        } catch (ClosingScheduleDataException $e) {
            report($e);

            return null;
        }

        $rows = $order->items
            ->sortBy(fn (PurchaseOrderItem $item): string => $item->asset->asset_number, SORT_STRING)
            ->map(function (PurchaseOrderItem $item) use ($candidates): array {
                $candidate = $candidates[strtolower($item->asset->id)];

                return [
                    'asset_id' => $item->asset->id,
                    'asset_number' => $item->asset->asset_number,
                    'name' => $item->asset->item->name,
                    'next_due_at' => $candidate['next_due_at'],
                    'outcome' => $candidate['outcome'],
                    'skip_reason' => $candidate['skip_reason'],
                ];
            })
            ->all();

        return [
            'items' => array_values($rows),
            'advance_count' => count(array_filter($rows, fn (array $row): bool => $row['outcome'] === 'advance')),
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
