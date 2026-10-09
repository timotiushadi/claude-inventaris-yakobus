<?php

namespace App\Support\Assets;

use App\Contracts\Assets\AssetTransactionConditions;
use App\Enums\AssetTransferKind;
use App\Exceptions\AssetTransferException;
use App\Models\Asset;
use App\Models\AssetTransfer;
use App\Models\Location;
use App\Models\MasterStatus;
use App\Models\TransferReason;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya penulis `assets.location_id` dan riwayat pemindahan
 * `asset_transfers` (BR-19, BR-20, BR-130, G-72), checkpoint 5.1a. Perubahan
 * lokasi di luar kelas ini ditolak penjaga di {@see Asset::booted()}; satu-satunya
 * pemanggil `Asset::unlocking(['location_id'], ...)` ada di sini.
 *
 * Dalam satu transaksi (tanpa retry) dan dengan urutan kunci baku (G-70) --
 * aset (eksklusif) -> Ruangan tujuan (bersama) -> Alasan Pemindahan (bersama):
 *
 *  1. Baris aset dikunci (`lockForUpdate`); semua pembacaan sesudahnya dari baris
 *     terkunci itu, bukan dari instans pemanggil yang bisa basi.
 *  2. `expected_location_id` dibandingkan PALING AWAL dengan lokasi terkini; beda =
 *     `stale_location` (G-70 butir 3), apa pun larangan lainnya.
 *  3. Larangan dibaca dari penanda `mengunci_transaksi` langsung -- BUKAN
 *     {@see MasterStatus::isOwnedByProcess()}, karena status buatan Admin yang
 *     mengunci juga melarang (BR-138, BR-165, G-72 butir 1) -- lalu `is_on_loan`
 *     (G-76) dan PO aktif (BR-137, lewat {@see AssetTransactionConditions}, G-71).
 *  4. Tujuan harus Ruangan aktif, tidak dibuang, di tenant aset (BR-139), bukan
 *     placeholder "Tidak Diketahui" (G-74), dan berbeda dari lokasi sekarang.
 *     Barisnya dikunci BERSAMA supaya Ruangan tidak DINONAKTIFKAN di tengah
 *     pemindahan. Pembuangan (discard) tetap celah yang diketahui (G-66) dan Fase 5
 *     tidak punya rute buang Ruangan (G-69), jadi kunci ini tidak diklaim menutupnya.
 *  5. Alasan wajib dari master aktif di tenant yang sama (BR-141), juga dikunci bersama.
 *  6. Periode Stock Opname berjalan tanpa konfirmasi = ditolak; dengan konfirmasi
 *     baris riwayat diberi penanda (BR-142).
 *
 * Yang TIDAK disentuh: Divisi Pengelola (BR-140), nomor aset (BR-12), status,
 * `is_on_loan`, `location_needs_verification` (memindah KELUAR dari placeholder
 * boleh; penandanya tetap, G-74/C19), dan komponen Tipe B yang tak punya kolom
 * lokasi dan ikut induknya (BR-66, BR-149, G-75).
 */
class AssetMover
{
    public function __construct(
        protected AssetTransactionConditions $conditions,
    ) {}

    /**
     * Pindahkan satu aset secara permanen (SCR-F02).
     *
     * @param  string  $expectedLocationId  lokasi aset yang dilihat pengguna saat membuka form
     *
     * @throws AssetTransferException
     */
    public function move(
        Asset $asset,
        string $toLocationId,
        string $reasonId,
        string $expectedLocationId,
        User $by,
        bool $auditPeriodConfirmed = false,
    ): AssetTransfer {
        return $this->moveOne($asset, $toLocationId, $reasonId, $expectedLocationId, $by, $auditPeriodConfirmed, AssetTransferKind::Permanen, null);
    }

    /**
     * Alasan larangan pindah yang berlaku untuk aset ini, atau null bila boleh
     * (BR-137, BR-138, G-72, G-76). Satu-satunya sumber aturan larangan: dipakai
     * {@see self::moveOne()} pada baris yang SUDAH terkunci, dan dipakai Detail Aset
     * serta kartu scan TANPA kunci sebagai petunjuk saja (hasilnya bisa basi; yang
     * menentukan tetap pemindahan itu sendiri). Urutan: status mengunci, sedang
     * dipinjam, PO aktif. Penanda `mengunci_transaksi` dibaca langsung, bukan lewat
     * `isOwnedByProcess()`, karena status buatan Admin yang mengunci juga melarang.
     *
     * @return string|null salah satu `AssetTransferException::REASON_*`
     */
    public function blockingReason(Asset $asset): ?string
    {
        $status = MasterStatus::withTrashed()->findOrFail($asset->master_status_id);

        if ($status->mengunci_transaksi) {
            return AssetTransferException::REASON_STATUS_LOCKED;
        }

        if ($asset->is_on_loan) {
            return AssetTransferException::REASON_ON_LOAN;
        }

        if ($this->conditions->isInActivePurchaseOrder($asset)) {
            return AssetTransferException::REASON_IN_ACTIVE_PURCHASE_ORDER;
        }

        return null;
    }

    /**
     * Inti pemindahan satu aset; dipakai ulang Pemindahan Massal di 5.3
     * (`kind = massal` dan `transfer_batch_id`).
     *
     * @throws AssetTransferException
     */
    protected function moveOne(
        Asset $asset,
        string $toLocationId,
        string $reasonId,
        string $expectedLocationId,
        User $by,
        bool $auditPeriodConfirmed,
        AssetTransferKind $kind,
        ?string $batchId,
    ): AssetTransfer {
        $transfer = DB::transaction(function () use ($asset, $toLocationId, $reasonId, $expectedLocationId, $by, $auditPeriodConfirmed, $kind, $batchId): AssetTransfer {
            /** @var Asset $locked */
            $locked = Asset::query()->lockForUpdate()->findOrFail($asset->getKey());

            // Tak peka huruf: aturan `uuid` menerima huruf besar, UUID tersimpan huruf kecil.
            if (strtolower((string) $locked->location_id) !== strtolower($expectedLocationId)) {
                throw AssetTransferException::staleLocation($locked->id, $expectedLocationId, $locked->location_id);
            }

            $blocking = $this->blockingReason($locked);

            if ($blocking !== null) {
                throw AssetTransferException::forBlockingReason($blocking, $locked);
            }

            /** @var Location|null $to */
            $to = Location::query()
                ->where('tenant_id', $locked->tenant_id)
                ->whereKey($toLocationId)
                ->sharedLock()
                ->first();

            if ($to === null || ! $to->isRoom() || ! $to->is_active) {
                throw AssetTransferException::destinationUnavailable($locked->id);
            }

            if ($to->isUnknownPlaceholderRoom()) {
                throw AssetTransferException::destinationPlaceholder($locked->id);
            }

            if ($to->id === $locked->location_id) {
                throw AssetTransferException::sameLocation($locked->id);
            }

            /** @var TransferReason|null $reason */
            $reason = TransferReason::query()
                ->where('tenant_id', $locked->tenant_id)
                ->whereKey($reasonId)
                ->sharedLock()
                ->first();

            if ($reason === null || ! $reason->is_active) {
                throw AssetTransferException::reasonUnavailable($locked->id);
            }

            $periodId = $this->conditions->runningAuditPeriodId($locked->tenant_id);

            if ($periodId !== null && ! $auditPeriodConfirmed) {
                throw AssetTransferException::auditConfirmationRequired($locked->id);
            }

            $transfer = new AssetTransfer([
                'asset_id' => $locked->id,
                'from_location_id' => $locked->location_id,
                'to_location_id' => $to->id,
                'master_transfer_reason_id' => $reason->id,
                'kind' => $kind,
                'transfer_batch_id' => $batchId,
                'during_audit_period' => $periodId !== null,
                'stock_opname_period_id' => $periodId,
                'is_cancellation' => false,
                'cancels_transfer_id' => null,
                'created_by' => $by->id,
            ]);
            // Tenant riwayat selalu tenant asetnya (ADR-0001), bukan tebakan konteks.
            $transfer->tenant_id = $locked->tenant_id;
            $transfer->save();

            Asset::unlocking(['location_id'], function () use ($locked, $to, $by): void {
                $locked->location_id = $to->id;
                $locked->updated_by = $by->id;
                $locked->save();
            });

            return $transfer;
        });

        $asset->refresh();
        $asset->unsetRelation('location');

        return $transfer;
    }
}
