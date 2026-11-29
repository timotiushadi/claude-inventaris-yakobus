<?php

namespace App\Support\Maintenance;

use App\Contracts\PurchaseOrders\ClosingScheduleAdvancer;
use App\Exceptions\ClosingScheduleDataException;
use App\Exceptions\PurchaseOrderException;
use App\Models\Asset;
use App\Models\AssetMaintenanceSchedule;
use App\Models\MasterStatus;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\VendorWorkItem;
use App\Support\Assets\FiscalCalendar;
use App\Support\PurchaseOrders\PurchaseOrderRules;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * Memajukan Jadwal Pemeliharaan aset PO saat PO Ditutup (checkpoint 6.11e, Q-G4 = C): tanggal pemeliharaan = tanggal selesai
 * vendor tiap aset menurut WIB (Q-I1 = A); aset tanpa jadwal aktif, "Tidak dapat diperbaiki", atau yang pemeliharaan
 * terakhirnya lebih baru DILEWATI (Q-I2, Q-I3, Q-I4); jadwal tidak pernah dibuat dari sini. TIDAK menulis catatan pemeliharaan,
 * biaya, atau kolom aset, dan tidak meninggalkan jejak baru selain `updated_by` dan `last_maintained_at` (Q-I8 = A).
 *
 * Kelas ini TIDAK menulis jadwal sendiri: satu-satunya penulisnya {@see MaintenanceScheduleEditor::applyVendorCompletion()}.
 * Di sini hanya bacaan biasa (tanpa kunci): baris kerja vendor dan id jadwal. `where/whereIn('asset_id')` TIDAK PERNAH digabung
 * kunci (gap lock di UNIQUE, M63).
 */
class VendorCompletionScheduleAdvancer implements ClosingScheduleAdvancer
{
    public function __construct(protected MaintenanceScheduleEditor $editor) {}

    public function normalizeExpected(mixed $expected): array
    {
        if (! is_array($expected) || count($expected) > PurchaseOrderRules::MAX_ITEMS) {
            throw PurchaseOrderException::schedulesInvalid();
        }

        $normalized = [];

        foreach ($expected as $assetId => $nextDueAt) {
            if (! is_string($assetId) || ! Str::isUuid($assetId) || ! is_string($nextDueAt) || FiscalCalendar::parseStrictDate($nextDueAt) === null) {
                throw PurchaseOrderException::schedulesInvalid();
            }

            $key = strtolower($assetId);

            if (isset($normalized[$key])) {
                throw PurchaseOrderException::schedulesInvalid();
            }

            $normalized[$key] = $nextDueAt;
        }

        return $normalized;
    }

    public function candidates(PurchaseOrder $order, iterable $assets): array
    {
        $byId = [];

        foreach ($assets as $asset) {
            $byId[strtolower($asset->id)] = $asset;
        }

        if ($byId === []) {
            return [];
        }

        $ids = PurchaseOrderRules::sortedAssetIds(array_keys($byId));
        $work = $this->finishedWork($order, $ids);
        $schedules = AssetMaintenanceSchedule::query()->whereIn('asset_id', $ids)->get()
            ->keyBy(fn (AssetMaintenanceSchedule $schedule): string => strtolower($schedule->asset_id));
        $statuses = MasterStatus::withTrashed()
            ->whereIn('id', array_values(array_unique(array_map(fn (Asset $asset): string => $asset->master_status_id, array_values($byId)))))
            ->get()
            ->keyBy('id');
        $candidates = [];

        foreach ($ids as $id) {
            $item = $this->workFor($work, $id, $order);
            $schedule = $schedules->get($id);
            $status = $statuses->get($byId[$id]->master_status_id)
                ?? throw new ClosingScheduleDataException("Status aset [{$id}] tidak ditemukan.");
            $reason = $this->editor->vendorCompletionBlockingReason($schedule, $item->is_unrepairable, $status, $item->finishedOn());

            $candidates[$id] = [
                'next_due_at' => $schedule?->next_due_at?->toDateString(),
                'outcome' => $reason === null ? 'advance' : 'skip',
                'skip_reason' => $reason,
            ];
        }

        return $candidates;
    }

    public function advanceForClosedOrder(PurchaseOrder $lockedOrder, array $lockedAssets, array $expected, User $by): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Pembaruan jadwal saat PO Ditutup wajib berjalan di dalam transaksi Ditutup.');
        }

        // Murni, sebelum satu pun bacaan atau tulisan: dialog menyebut aset yang bukan isi PO.
        if (array_diff_key($expected, $lockedAssets) !== []) {
            throw PurchaseOrderException::scheduleChanged((string) $lockedOrder->getKey());
        }

        $ids = PurchaseOrderRules::sortedAssetIds(array_keys($lockedAssets));
        // Bacaan biasa SESUDAH kunci aset: penulis jadwal lain mengunci aset lebih dulu, jadi tidak ada yang dapat menyelip.
        $work = $this->finishedWork($lockedOrder, $ids);
        $scheduled = array_fill_keys(
            AssetMaintenanceSchedule::query()->whereIn('asset_id', $ids)->pluck('asset_id')->map(fn (string $id): string => strtolower($id))->all(),
            true,
        );
        $advanced = [];

        foreach ($ids as $id) {
            $item = $this->workFor($work, $id, $lockedOrder);

            if (! isset($scheduled[$id])) {
                continue;
            }

            $result = $this->editor->applyVendorCompletion($lockedAssets[$id], $item->finishedOn(), $by, $item->is_unrepairable);

            if ($result['reason'] === null) {
                $advanced[$id] = (string) $result['previous'];
            }
        }

        ksort($advanced, SORT_STRING);
        ksort($expected, SORT_STRING);

        // Beda sedikit pun (tenggat lain, aset kurang atau lebih) = seluruh Ditutup ditolak; transaksi pemanggil menggulung tulisan.
        if ($advanced !== $expected) {
            throw PurchaseOrderException::scheduleChanged((string) $lockedOrder->getKey());
        }
    }

    /**
     * Baris kerja vendor yang selesai milik PO, kunci = id aset huruf kecil. Bacaan biasa.
     *
     * @param  list<string>  $assetIds
     * @return Collection<string, VendorWorkItem>
     */
    protected function finishedWork(PurchaseOrder $order, array $assetIds): Collection
    {
        return VendorWorkItem::query()
            ->where('purchase_order_id', $order->getKey())
            ->whereIn('asset_id', $assetIds)
            ->whereNotNull('finished_at')
            ->get(['id', 'asset_id', 'finished_at', 'is_unrepairable'])
            ->keyBy(fn (VendorWorkItem $item): string => strtolower($item->asset_id));
    }

    /**
     * PO yang sampai Selesai sudah lolos crosscheck: tiap asetnya punya baris kerja selesai. Selain itu data rusak.
     *
     * @param  Collection<string, VendorWorkItem>  $work
     */
    protected function workFor(Collection $work, string $assetId, PurchaseOrder $order): VendorWorkItem
    {
        return $work->get($assetId)
            ?? throw new ClosingScheduleDataException("Aset [{$assetId}] pada PO [{$order->getKey()}] tidak punya baris kerja vendor selesai.");
    }
}
