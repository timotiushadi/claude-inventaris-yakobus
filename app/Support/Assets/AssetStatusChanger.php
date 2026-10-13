<?php

namespace App\Support\Assets;

use App\Enums\AssetStatusChangeSource;
use App\Exceptions\AssetStatusException;
use App\Models\Asset;
use App\Models\AssetStatusHistory;
use App\Models\MasterStatus;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya penulis riwayat status aset dan `assets.master_status_id`
 * (BR-19, BR-20, BR-21), checkpoint 4.4a. Perubahan status di luar kelas ini
 * ditolak penjaga di {@see Asset::booted()}.
 *
 * Dalam satu transaksi: baris aset dikunci (`lockForUpdate`), status terkini
 * dibaca dari baris terkunci itu -- bukan dari instans yang dibawa pemanggil,
 * yang bisa basi -- lalu riwayat ditulis dan status aset diperbarui. Status
 * tujuan harus berbeda, aktif, dan bukan status milik proses
 * ({@see MasterStatus::isOwnedByProcess()}); aset yang sedang berstatus milik
 * proses juga tidak dapat diubah manual. Yang diperiksa hanya penanda
 * (BR-165). Perubahan status tidak menyentuh nomor aset, lokasi, atau nilai
 * buku.
 */
class AssetStatusChanger
{
    /**
     * Zona untuk menghitung tahun buku: aplikasi berjalan di UTC, sedangkan
     * tahun buku gereja mengikuti kalender WIB (ADR-0007 D-02).
     */
    public const FISCAL_TIMEZONE = FiscalCalendar::TIMEZONE;

    /**
     * Ubah status secara manual di luar audit (SCR-C16). Catatan wajib.
     *
     * @throws AssetStatusException
     */
    public function changeManually(Asset $asset, MasterStatus $target, User $by, string $note): AssetStatusHistory
    {
        $note = trim($note);

        if ($note === '') {
            throw AssetStatusException::noteRequired();
        }

        return $this->change($asset, $target, $by, AssetStatusChangeSource::Manual, null, $note, guardProcessStatuses: true);
    }

    /**
     * Pasang status bawaan Dihibahkan pada aset asal saat BA Hibah final diunggah (checkpoint
     * 5.6a, G-82, G-171). Satu-satunya jalan status Dihibahkan dipasang; dipanggil
     * `InterTenantGrantor` di dalam transaksinya (savepoint bersarang, baris aset sudah
     * terkunci olehnya). Sumber `InterTenantGrant`, `source_id` = id catatan Buku. Status
     * milik proses TIDAK dijaga di sini: justru prosesnya yang memasang.
     *
     * @throws AssetStatusException
     */
    public function markGrantedInterTenant(Asset $asset, string $transferId, User $by, string $note): AssetStatusHistory
    {
        $target = MasterStatus::query()->where('code', MasterStatus::CODE_GRANTED)->where('is_system', true)->first();

        if ($target === null) {
            throw AssetStatusException::targetUnavailable('Dihibahkan');
        }

        return $this->change($asset, $target, $by, AssetStatusChangeSource::InterTenantGrant, $transferId, $note, guardProcessStatuses: false);
    }

    /**
     * @throws AssetStatusException
     */
    protected function change(
        Asset $asset,
        MasterStatus $target,
        User $by,
        AssetStatusChangeSource $source,
        ?string $sourceId,
        ?string $note,
        bool $guardProcessStatuses,
    ): AssetStatusHistory {
        $history = DB::transaction(function () use ($asset, $target, $by, $source, $sourceId, $note, $guardProcessStatuses): AssetStatusHistory {
            /** @var Asset $locked */
            $locked = Asset::query()->lockForUpdate()->findOrFail($asset->getKey());

            $current = MasterStatus::withTrashed()->findOrFail($locked->master_status_id);
            $next = MasterStatus::query()->find($target->id);

            if ($next === null || ! $next->is_active) {
                throw AssetStatusException::targetUnavailable($target->name);
            }

            if ($next->is($current)) {
                throw AssetStatusException::sameStatus($current->name);
            }

            if ($guardProcessStatuses) {
                if ($next->isOwnedByProcess()) {
                    throw AssetStatusException::targetOwnedByProcess($next->name);
                }

                if ($current->isOwnedByProcess()) {
                    throw AssetStatusException::sourceOwnedByProcess($current->name);
                }
            }

            $history = new AssetStatusHistory([
                'asset_id' => $locked->id,
                'from_status_id' => $current->id,
                'to_status_id' => $next->id,
                'source_type' => $source,
                'source_id' => $sourceId,
                'note' => $note,
                'fiscal_year' => Carbon::now(self::FISCAL_TIMEZONE)->year,
                'changed_by' => $by->id,
            ]);
            // Tenant riwayat selalu tenant asetnya (ADR-0001), bukan tebakan konteks.
            $history->tenant_id = $locked->tenant_id;
            $history->save();

            Asset::unlocking(['master_status_id'], function () use ($locked, $next, $by): void {
                $locked->master_status_id = $next->id;
                $locked->updated_by = $by->id;
                $locked->save();
            });

            return $history;
        });

        $asset->refresh();
        $asset->unsetRelation('status');

        return $history;
    }
}
