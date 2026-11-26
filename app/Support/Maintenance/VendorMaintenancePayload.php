<?php

namespace App\Support\Maintenance;

use App\Enums\PurchaseOrderStatus;
use App\Models\Asset;
use App\Models\User;
use App\Models\VendorWorkItem;
use App\Support\Assets\FiscalCalendar;
use App\Support\Authorization\AbilityResolver;

/**
 * Baris pekerjaan vendor untuk tab Riwayat Pemeliharaan Detail Aset (checkpoint 6.11d, Q-G5 = A, Q-H4 = A, Q-H4b = A). HANYA MEMBACA
 * `vendor_work_items` yang sudah selesai (`finished_at` terisi) untuk aset itu lewat model ber-TenantScope; TIDAK PERNAH menulis
 * `asset_maintenances` (penjaga K32) dan tidak menyentuh penulis vendor atau pemeliharaan internal. Daftar putih literal: TANPA foto, id,
 * catatan URGENT (hanya penanda `is_unrepairable`), tenant, atau jalur berkas. Visibilitas: seluruh baris bagi pemegang `asset.view`
 * (biaya = `total_price` baris PO, ikut ke semua pemegang `asset.view`, paritas G-211); nomor PO dan tautan Detail PO hanya bagi
 * pemegang `maintenance.view`. Baris dari PO Dibatalkan tampil TANPA biaya dan bertanda `po_cancelled` (Q-H4b = A).
 *
 * {@see self::merge()} adalah SATU-SATUNYA tempat urutan gabungan (tanggal menurun lalu waktu menurun, di PHP) dengan catatan internal
 * ({@see MaintenanceRecordPayload}). Jumlah kueri konstan: baris kerja + PO + baris PO.
 */
class VendorMaintenancePayload
{
    /** Batas baris vendor yang dikirim (sama dengan batas catatan internal). */
    public const LIMIT = 50;

    public function __construct(protected AbilityResolver $abilities) {}

    /**
     * @return array<int, array{source: string, finished_on: string, started_at: string, finished_at: string, cost: string|null, po_cancelled: bool, po_number: string|null, po_url: string|null, is_unrepairable: bool, work_note: string|null}>|null null bila bukan pemegang `asset.view`
     */
    public function rows(User $user, Asset $asset): ?array
    {
        if (! $this->abilities->has($user, 'asset.view')) {
            return null;
        }

        $canSeeOrder = $this->abilities->has($user, 'maintenance.view');

        return VendorWorkItem::query()
            ->where('asset_id', $asset->getKey())
            ->whereNotNull('finished_at')
            ->with(['purchaseOrder:id,po_number,status', 'purchaseOrderItem:id,total_price'])
            ->orderByDesc('finished_at')
            ->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get(['id', 'purchase_order_id', 'purchase_order_item_id', 'started_at', 'finished_at', 'work_note', 'is_unrepairable'])
            ->map(function (VendorWorkItem $item) use ($canSeeOrder): array {
                $order = $item->purchaseOrder;
                $cancelled = $order->status === PurchaseOrderStatus::Dibatalkan;

                return [
                    'source' => 'vendor',
                    'finished_on' => $item->finished_at->setTimezone(FiscalCalendar::TIMEZONE)->toDateString(),
                    'started_at' => $item->started_at->toIso8601String(),
                    'finished_at' => $item->finished_at->toIso8601String(),
                    'cost' => $cancelled ? null : $item->purchaseOrderItem->total_price,
                    'po_cancelled' => $cancelled,
                    'po_number' => $canSeeOrder ? $order->po_number : null,
                    'po_url' => $canSeeOrder ? route('purchase-orders.show', $order, absolute: false) : null,
                    'is_unrepairable' => (bool) $item->is_unrepairable,
                    'work_note' => $item->work_note,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Gabungan catatan internal (6.3a) dan baris vendor, SATU urutan: tanggal pekerjaan menurun, lalu waktu menurun (waktu catat internal /
     * waktu selesai vendor). Baris internal diberi `source = 'internal'`; nilainya tidak diubah.
     *
     * @param  array<int, array<string, mixed>>  $internal  `MaintenanceRecordPayload` `maintenance_records`
     * @param  array<int, array<string, mixed>>  $vendor  {@see self::rows()}
     * @return array<int, array<string, mixed>>
     */
    public function merge(array $internal, array $vendor): array
    {
        $entries = [];

        foreach ($internal as $row) {
            $entries[] = [
                'date' => (string) $row['maintenance_date'],
                'at' => $this->timestamp((string) $row['created_at']),
                'row' => ['source' => 'internal', ...$row],
            ];
        }

        foreach ($vendor as $row) {
            $entries[] = [
                'date' => (string) $row['finished_on'],
                'at' => $this->timestamp((string) $row['finished_at']),
                'row' => $row,
            ];
        }

        usort($entries, fn (array $a, array $b): int => [$b['date'], $b['at']] <=> [$a['date'], $a['at']]);

        return array_map(fn (array $entry): array => $entry['row'], $entries);
    }

    private function timestamp(string $iso): int
    {
        return (int) strtotime($iso);
    }
}
