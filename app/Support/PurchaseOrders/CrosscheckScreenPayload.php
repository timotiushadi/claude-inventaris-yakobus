<?php

namespace App\Support\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use App\Models\VendorWorkItem;
use App\Models\VendorWorkPhoto;
use App\Support\VendorWork\VendorWorkCrosscheck;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Lang;

/**
 * Bagian "Crosscheck" Detail PO (SCR-G14, checkpoint 6.11b, FR-14, BR-46). HANYA membaca (bacaan biasa; tanpa kunci dan transaksi).
 *
 *  - `can_view` = Policy `viewCrosscheck`; `crosscheck` (angka + baris per aset) HANYA bagi pemegangnya, selain itu null TANPA kueri.
 *    Tab hanya ditawarkan pada PO yang sudah/sedang dikerjakan (Dalam Pengerjaan, Selesai, Ditutup).
 *  - `complete_blocked_reason` = TEKS alasan tombol Nyatakan Selesai nonaktif; hanya bagi pemegang Policy `complete` pada PO Dalam
 *    Pengerjaan (selain itu null). Aturannya SATU sumber: {@see PurchaseOrderLifecycle::completionBlockingReason()} (murni) dengan
 *    keadaan sesi terbuka dari {@see PurchaseOrderLifecycle::hasOpenSession()} (sama dengan penjaga inti) dan angka dari
 *    {@see VendorWorkCrosscheck::forOrder()}. Bukan penentu: penentu tetap inti saat tombol dipakai.
 *
 * Daftar putih literal. Per aset: nomor, nama, status kerja, jam mulai/selesai (ISO), jumlah foto sebelum/sesudah, catatan pengerjaan,
 * `is_unrepairable`, catatan URGENT. TANPA foto, id internal (aset, baris kerja, sesi), jalur berkas, token, dan sidik. Teks bebas vendor
 * dirender klien sebagai teks React. Urutan baris: nomor aset (PHP). Kueri konstan terhadap jumlah baris.
 */
class CrosscheckScreenPayload
{
    /** Status PO yang menampilkan tab Crosscheck. */
    private const STATUSES = [PurchaseOrderStatus::DalamPengerjaan, PurchaseOrderStatus::Selesai, PurchaseOrderStatus::Ditutup];

    /**
     * @return array{can_view: bool, crosscheck: array<string, mixed>|null, complete_blocked_reason: string|null}
     */
    public function for(User $user, PurchaseOrder $order, CarbonInterface $now): array
    {
        $canView = $user->can('viewCrosscheck', $order) && in_array($order->status, self::STATUSES, true);
        $canComplete = $user->can('complete', $order) && $order->status->canTransitionTo(PurchaseOrderStatus::Selesai);

        if (! $canView && ! $canComplete) {
            return ['can_view' => false, 'crosscheck' => null, 'complete_blocked_reason' => null];
        }

        $orderId = (string) $order->getKey();
        $summary = VendorWorkCrosscheck::forOrder($orderId, null);
        $hasOpenSession = $order->status === PurchaseOrderStatus::DalamPengerjaan
            ? PurchaseOrderLifecycle::hasOpenSession($orderId, $now)
            : false;
        $reason = PurchaseOrderLifecycle::completionBlockingReason($summary, $hasOpenSession);

        return [
            'can_view' => $canView,
            'crosscheck' => $canView ? $this->body($order, $summary, $hasOpenSession) : null,
            'complete_blocked_reason' => $canComplete && $reason !== null
                ? Lang::string('ui.purchase_order.crosscheck.blocked.'.$reason)
                : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return array<string, mixed>
     */
    protected function body(PurchaseOrder $order, array $summary, bool $hasOpenSession): array
    {
        $orderId = (string) $order->getKey();
        $work = VendorWorkItem::query()->where('purchase_order_id', $orderId)->get()->keyBy('purchase_order_item_id');
        $counts = [];

        if ($work->isNotEmpty()) {
            foreach (VendorWorkPhoto::query()->whereIn('vendor_work_item_id', $work->pluck('id')->all())
                ->selectRaw('vendor_work_item_id, kind, count(*) as total')->groupBy('vendor_work_item_id', 'kind')->get() as $row) {
                $counts[$row->vendor_work_item_id][$row->kind->value] = (int) $row->getAttribute('total');
            }
        }

        $assets = $order->items
            ->sortBy(fn (PurchaseOrderItem $item): string => $item->asset->asset_number, SORT_STRING)
            ->map(function (PurchaseOrderItem $item) use ($work, $counts): array {
                $row = $work->get($item->id);
                $started = $row !== null;
                $finished = $started && $row->finished_at !== null;

                return [
                    'asset_number' => $item->asset->asset_number,
                    'name' => $item->asset->item->name,
                    'state' => $finished ? 'finished' : ($started ? 'in_progress' : 'not_started'),
                    'started_at' => $row?->started_at->toIso8601String(),
                    'finished_at' => $row?->finished_at?->toIso8601String(),
                    'photos_before' => $started ? ($counts[$row->id]['before'] ?? 0) : 0,
                    'photos_after' => $started ? ($counts[$row->id]['after'] ?? 0) : 0,
                    'work_note' => $row?->work_note,
                    'is_unrepairable' => $finished && (bool) $row->is_unrepairable,
                    'urgent_note' => $finished && $row->is_unrepairable ? $row->urgent_note : null,
                ];
            })
            ->values()->all();

        return [
            'summary' => [
                'items_total' => $summary['items_total'],
                'finished_total' => $summary['finished_total'],
                'in_progress' => $summary['in_progress'],
                'not_started' => $summary['not_started'],
                'unrepairable_count' => $summary['unrepairable_count'],
                'incomplete' => $summary['incomplete'],
                'passes' => VendorWorkCrosscheck::passes($summary),
            ],
            'has_open_session' => $hasOpenSession,
            'assets' => $assets,
        ];
    }
}
