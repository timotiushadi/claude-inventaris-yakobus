<?php

namespace App\Support\Assets;

use App\Models\Asset;
use App\Models\MasterStatus;

/**
 * Satu sumber aturan "status aset mengunci transaksi" (BR-138, BR-165, G-72
 * butir 1, G-86). Dipakai {@see AssetMover::blockingReason()} dan
 * {@see AssetLoanRecorder::blockingReason()}. Penanda `mengunci_transaksi` dibaca
 * langsung dari baris status -- BUKAN {@see MasterStatus::isOwnedByProcess()} --
 * karena status buatan Admin yang mengunci juga melarang.
 */
final class TransactionLockingStatus
{
    /**
     * Apakah status aset ini mengunci transaksi.
     *
     * @param  bool  $lockStatus  true hanya di jalur berkunci (aset sudah dikunci eksklusif): baris
     *                            `master_statuses` dibaca dengan kunci bersama sehingga selalu terkini
     *                            walau snapshot transaksi sudah terbentuk; relasi yang dimuat diabaikan.
     *                            Tanpa kunci, relasi `status` yang sudah dimuat dipakai (daftar F01,
     *                            satu kueri untuk banyak baris).
     */
    public static function locks(Asset $asset, bool $lockStatus = false): bool
    {
        if ($lockStatus) {
            $status = MasterStatus::withTrashed()->whereKey($asset->master_status_id)->sharedLock()->firstOrFail();
        } else {
            $status = $asset->relationLoaded('status')
                ? $asset->status
                : MasterStatus::withTrashed()->findOrFail($asset->master_status_id);
        }

        return (bool) $status->mengunci_transaksi;
    }
}
