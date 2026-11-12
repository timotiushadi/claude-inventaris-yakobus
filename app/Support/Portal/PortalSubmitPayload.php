<?php

namespace App\Support\Portal;

use App\Models\VendorWorkItem;
use App\Support\VendorWork\VendorWorkCrosscheck;
use App\Support\WorkSessions\WorkSessionManager;

/**
 * Payload SCR-H06 (ringkasan sebelum Kirim; checkpoint 6.8b, ADR-0013 butir 19): daftar putih berupa larik literal. Angka dari
 * {@see VendorWorkCrosscheck::forOrder()} ditambah satu kueri nomor aset yang masih berjalan. `blocked_reason` dari FUNGSI MURNI
 * {@see WorkSessionManager::submitBlockingReason()} (satu sumber dengan penulis Kirim); hanya petunjuk, penentu tetap penulis atas
 * sesi terkunci. TANPA id apa pun, tenant, harga, SPK, dan pelaku.
 */
final class PortalSubmitPayload
{
    /**
     * @return array{po_number: string, counts: array{total: int, not_started: int, in_progress: int, finished: int, finished_in_session: int}, in_progress: list<string>, can_submit: bool, blocked_reason: string|null}
     */
    public static function for(PortalVisit $visit): array
    {
        $summary = VendorWorkCrosscheck::forOrder($visit->order->id, $visit->session->id);
        $blocked = WorkSessionManager::submitBlockingReason($summary);

        $running = VendorWorkItem::query()
            ->where('purchase_order_id', $visit->order->id)
            ->whereNull('finished_at')
            ->with('asset:id,asset_number')
            ->get()
            ->map(fn (VendorWorkItem $item): string => $item->asset->asset_number)
            ->all();
        sort($running, SORT_STRING);

        return [
            'po_number' => $visit->order->po_number,
            'counts' => [
                'total' => $summary['items_total'],
                'not_started' => $summary['not_started'],
                'in_progress' => $summary['in_progress'],
                'finished' => $summary['finished_total'],
                'finished_in_session' => $summary['finished_in_session'],
            ],
            'in_progress' => $running,
            'can_submit' => $blocked === null,
            'blocked_reason' => $blocked,
        ];
    }
}
