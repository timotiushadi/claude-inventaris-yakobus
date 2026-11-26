<?php

namespace App\Support\VendorWork;

use App\Models\PurchaseOrderItem;
use App\Models\VendorWorkItem;
use App\Models\VendorWorkPhoto;

/**
 * Ringkasan silang (crosscheck) pekerjaan vendor terhadap isi PO (checkpoint 6.8a, Q-6.8-4 = A): fungsi MURNI
 * ({@see self::summarize()}), tidak disimpan, tanpa transisi, dan dipakai ulang 6.11. Pembacaan datanya ({@see self::forOrder()})
 * hanya bacaan biasa (tanpa kunci): pemanggil yang butuh snapshot konsisten (Kirim) memanggilnya SESUDAH mengunci sesi.
 *
 * Arti angka (semua per PO, kecuali `finished_in_session`):
 *  - `items_total`: jumlah baris PO; `finished_total`: baris kerja selesai (sesi mana pun); `finished_in_session`: yang diselesaikan
 *    sesi ini; `in_progress`: sudah dimulai tetapi belum selesai (sesi mana pun, BR-47); `not_started`: baris PO tanpa baris kerja;
 *  - `unrepairable_count`: baris kerja SELESAI bertanda "tidak dapat diperbaiki" (URGENT);
 *  - `incomplete`: nomor aset (terurut) yang sudah dimulai tetapi belum punya minimal `$minPerKind` foto sebelum DAN sesudah;
 *  - `matches_po`: seluruh baris PO selesai dan tidak ada yang berjalan (kerja vendor cocok dengan isi PO).
 */
final class VendorWorkCrosscheck
{
    /**
     * @param  list<string>  $poAssetNumbers  nomor aset seluruh baris PO
     * @param  list<array{asset_number: string, finished: bool, finished_in_session: bool, unrepairable: bool, before: int, after: int}>  $workRows  satu entri per baris kerja
     * @return array{items_total: int, finished_total: int, finished_in_session: int, in_progress: int, not_started: int, unrepairable_count: int, incomplete: list<string>, matches_po: bool}
     */
    public static function summarize(array $poAssetNumbers, array $workRows, int $minPerKind): array
    {
        $itemsTotal = count($poAssetNumbers);
        $started = count($workRows);
        $finished = array_values(array_filter($workRows, fn (array $row): bool => $row['finished']));
        $incomplete = array_values(array_map(
            fn (array $row): string => $row['asset_number'],
            array_filter($workRows, fn (array $row): bool => $row['before'] < $minPerKind || $row['after'] < $minPerKind),
        ));
        sort($incomplete, SORT_STRING);

        $inProgress = $started - count($finished);

        return [
            'items_total' => $itemsTotal,
            'finished_total' => count($finished),
            'finished_in_session' => count(array_filter($finished, fn (array $row): bool => $row['finished_in_session'])),
            'in_progress' => $inProgress,
            'not_started' => max(0, $itemsTotal - $started),
            'unrepairable_count' => count(array_filter($finished, fn (array $row): bool => $row['unrepairable'])),
            'incomplete' => $incomplete,
            'matches_po' => $itemsTotal > 0 && count($finished) === $itemsTotal && $inProgress === 0,
        ];
    }

    /**
     * Apakah pekerjaan vendor LOLOS crosscheck (BR-46, satu-satunya definisi, murni): kerja vendor cocok dengan isi PO
     * (`matches_po`: setiap baris PO selesai, tidak ada yang berjalan) dan tidak ada aset yang kekurangan foto
     * (`incomplete` kosong). Aset bertanda tidak dapat diperbaiki (URGENT) tetap dihitung selesai (FR-14). Dipakai penulis
     * Selesai (`PurchaseOrderLifecycle`, penentu) dan prapemeriksaan Kirim (`PurchaseOrderCompletion`, hanya petunjuk).
     *
     * @param  array{matches_po: bool, incomplete: list<string>}|array<string, mixed>  $summary  ringkasan {@see self::summarize()}
     */
    public static function passes(array $summary): bool
    {
        return ($summary['matches_po'] ?? false) === true && ($summary['incomplete'] ?? null) === [];
    }

    /**
     * Baca data PO lalu ringkas. `$sessionId` null (penilaian PO tanpa sesi, mis. Selesai oleh petugas) membuat `finished_in_session` = 0. Bacaan biasa dalam tenant aktif: empat kueri tetap berapa pun jumlah barisnya.
     *
     * @return array{items_total: int, finished_total: int, finished_in_session: int, in_progress: int, not_started: int, unrepairable_count: int, incomplete: list<string>, matches_po: bool}
     */
    public static function forOrder(string $orderId, ?string $sessionId): array
    {
        $poAssetNumbers = [];

        foreach (PurchaseOrderItem::query()->where('purchase_order_id', $orderId)->with('asset:id,asset_number')->get() as $row) {
            $poAssetNumbers[] = $row->asset->asset_number;
        }

        $items = VendorWorkItem::query()->where('purchase_order_id', $orderId)->with('asset:id,asset_number')->get();
        $counts = [];

        if ($items->isNotEmpty()) {
            foreach (VendorWorkPhoto::query()->whereIn('vendor_work_item_id', $items->pluck('id')->all())
                ->selectRaw('vendor_work_item_id, kind, count(*) as total')->groupBy('vendor_work_item_id', 'kind')->get() as $row) {
                $counts[$row->vendor_work_item_id][$row->kind->value] = (int) $row->getAttribute('total');
            }
        }

        $rows = [];

        foreach ($items as $item) {
            $rows[] = [
                'asset_number' => $item->asset->asset_number,
                'finished' => $item->finished_at !== null,
                'finished_in_session' => $sessionId !== null && $item->finished_work_session_id === $sessionId,
                'unrepairable' => (bool) $item->is_unrepairable,
                'before' => $counts[$item->id]['before'] ?? 0,
                'after' => $counts[$item->id]['after'] ?? 0,
            ];
        }

        return self::summarize($poAssetNumbers, $rows, (int) config('inventory.vendor_photo.min_per_kind_to_finish'));
    }
}
