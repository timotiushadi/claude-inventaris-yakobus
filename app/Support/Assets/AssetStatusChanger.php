<?php

namespace App\Support\Assets;

use App\Contracts\Assets\AssetTransactionConditions;
use App\Enums\AssetStatusChangeSource;
use App\Exceptions\AssetStatusException;
use App\Models\Asset;
use App\Models\AssetStatusHistory;
use App\Models\MasterStatus;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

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
     * Kontrak kondisi transaksi dipanggil malas lewat container (bukan konstruktor): subkelas anonim di test lama
     * (`new class extends AssetStatusChanger`) tidak punya argumen konstruktor, dan binding kontrak yang diganti test
     * (`app()->instance(...)`) tetap berlaku.
     */
    protected function conditions(): AssetTransactionConditions
    {
        return app(AssetTransactionConditions::class);
    }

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
     * SATU sumber aturan "status tidak boleh diubah MANUAL" (checkpoint 6.5a, K-2): aset berstatus milik proses
     * ({@see MasterStatus::isOwnedByProcess()}, BR-165) ATAU aset dalam PO aktif (BR-137, penanda pada baris aset,
     * {@see AssetTransactionConditions}). Dipakai `changeManually` pada baris TERKUNCI dan, tanpa kunci sebagai
     * petunjuk, oleh Detail Aset dan kartu scan (`change_status_blocked_reason`, `changeable_statuses = []`). Jangan
     * menulis ulang aturannya di controller. Hanya jalur manual yang memeriksa: `markGrantedInterTenant` (proses
     * hibah) dan usulan vendor yang disetujui ({@see self::applyVendorProposal()}, 6.9a, G-193) memakai method lain.
     * Perilaku fungsi ini TIDAK berubah oleh 6.9a: pengecualian usulan vendor hanya melompati pemeriksaan PO aktif di
     * `change()` (bendera `guardActivePurchaseOrder`), bukan di sini.
     *
     * @param  MasterStatus|null  $current  status aset yang sudah dibaca pemanggil (baris terkunci); null = relasi `status`
     * @return string|null `AssetStatusException::REASON_OWNED_BY_PROCESS_SOURCE` | `REASON_IN_ACTIVE_PURCHASE_ORDER`
     */
    public function manualChangeBlockingReason(Asset $asset, ?MasterStatus $current = null): ?string
    {
        $current ??= $asset->status;

        if ($current->isOwnedByProcess()) {
            return AssetStatusException::REASON_OWNED_BY_PROCESS_SOURCE;
        }

        if ($this->conditions()->isInActivePurchaseOrder($asset)) {
            return AssetStatusException::REASON_IN_ACTIVE_PURCHASE_ORDER;
        }

        return null;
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
     * Terapkan usulan status vendor yang disetujui petugas (checkpoint 6.9a, ADR-0013 butir 17, G-193). Satu-satunya pengecualian
     * larangan "aset dalam PO aktif" (BR-137): status berubah walau aset berpenanda PO aktif, dan penanda `active_purchase_order_id`
     * TIDAK disentuh. Aturan lain tetap: status tujuan aktif dan belum dibuang, BUKAN milik proses, berbeda dari status sekarang,
     * dan status sekarang bukan milik proses. Sumber `VendorProposal`, `source_id` = id usulan, catatan = catatan keputusan petugas
     * (`$by` = petugas, bukan vendor). Satu-satunya pemanggil: `VendorProposalDecider` (dijaga `VendorProposalSingleWriterGuardTest`),
     * yang sudah mengunci aset lebih dulu; `change()` membuka savepoint di dalam transaksi pemanggil. WAJIB di dalam transaksi.
     *
     * @throws AssetStatusException
     * @throws LogicException bila dipanggil di luar transaksi
     */
    public function applyVendorProposal(Asset $asset, MasterStatus $target, User $by, string $proposalId, string $note): AssetStatusHistory
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('applyVendorProposal() hanya boleh berjalan di dalam transaksi pemanggil yang sudah mengunci aset (ADR-0013 butir 17).');
        }

        return $this->change(
            $asset,
            $target,
            $by,
            AssetStatusChangeSource::VendorProposal,
            $proposalId,
            $note,
            guardProcessStatuses: true,
            guardActivePurchaseOrder: false,
        );
    }

    /**
     * @param  bool  $guardProcessStatuses  periksa status milik proses (tujuan dan asal) dan, bila `$guardActivePurchaseOrder`, PO aktif
     * @param  bool  $guardActivePurchaseOrder  hanya bermakna bersama `$guardProcessStatuses`; false HANYA untuk usulan vendor (G-193)
     *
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
        bool $guardActivePurchaseOrder = true,
    ): AssetStatusHistory {
        $history = DB::transaction(function () use ($asset, $target, $by, $source, $sourceId, $note, $guardProcessStatuses, $guardActivePurchaseOrder): AssetStatusHistory {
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

                if ($guardActivePurchaseOrder) {
                    $blocking = $this->manualChangeBlockingReason($locked, $current);

                    if ($blocking === AssetStatusException::REASON_OWNED_BY_PROCESS_SOURCE) {
                        throw AssetStatusException::sourceOwnedByProcess($current->name);
                    }

                    if ($blocking === AssetStatusException::REASON_IN_ACTIVE_PURCHASE_ORDER) {
                        throw AssetStatusException::inActivePurchaseOrder($locked->id);
                    }
                } elseif ($current->isOwnedByProcess()) {
                    // Usulan vendor (G-193): hanya PO aktif yang dikecualikan; aset yang dipegang proses resminya tetap tidak berubah.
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
