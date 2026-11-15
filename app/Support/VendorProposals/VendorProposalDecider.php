<?php

namespace App\Support\VendorProposals;

use App\Enums\VendorStatusProposalDecision;
use App\Exceptions\AssetStatusException;
use App\Exceptions\VendorProposalException;
use App\Models\Asset;
use App\Models\FollowUpItem;
use App\Models\MasterStatus;
use App\Models\User;
use App\Models\VendorStatusProposal;
use App\Support\Assets\AssetStatusChanger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * SATU-SATUNYA pemutus `vendor_status_proposals` (Setujui/Tolak) dan satu-satunya pembuat `follow_up_items` (ADR-0013 butir 14-19,
 * BR-43, BR-45, FR-15, checkpoint 6.9a). Pembuat usulan: `VendorWorkRecorder::propose()` (dijaga `VendorProposalSingleWriterGuardTest`).
 * Petugas Inventaris yang memutuskan; vendor tidak punya jalan ke sini.
 *
 * URUTAN KUNCI (rencana 6.9a §3.3; DILARANG menukar atau menambah bacaan di depannya, snapshot InnoDB, M66b):
 *  1. [DI LUAR transaksi, tanpa kunci] catatan keputusan diperiksa murni (trim, wajib, paling banyak {@see self::NOTE_MAX});
 *     id aset usulan dibaca dari baris usulan;
 *  2. BEGIN -> aset EKSKLUSIF lewat KUNCI UTAMA sebagai pernyataan PERTAMA (tanpa bacaan usulan sebelumnya);
 *  3. usulan EKSKLUSIF lewat KUNCI UTAMA; harus masih `menunggu` dan menunjuk aset yang sama (kalau tidak `already_decided`);
 *  4. Setujui saja: aturan murni {@see self::approveBlockingReason()} dengan penanda `assets.active_purchase_order_id` dibaca dari
 *     aset TERKUNCI (tanpa kunci PO dan tanpa `ActivePurchaseOrderConditions`; pemutus tidak pernah mengunci PO maupun sesi), lalu
 *     {@see AssetStatusChanger::applyVendorProposal()} (savepoint; `AssetStatusException` dipetakan ke alasan pemutus dan
 *     DILEMPAR ULANG supaya transaksi luar rollback);
 *  5. usulan diperbarui di dalam `VendorStatusProposal::unlocking()` (keputusan, pelaku, waktu, catatan, slot dikosongkan);
 *  6. INSERT `follow_up_items` berstatus `terbuka` (Setujui DAN Tolak masing-masing satu baris, FR-15).
 * Tolak = urutan yang sama tanpa langkah 4. Pemutus tidak mengunci Mitra, PO, sesi, maupun baris status (bacaan status biasa;
 * INSERT riwayat dan Tindak Lanjut memasang kunci BERSAMA lewat kunci asing pada `master_statuses`, `users`, `tenants`).
 * DILARANG `where('asset_id'|'pending_asset_id'|'purchase_order_id'|'vendor_work_item_id')->lockForUpdate()` (dijaga
 * `WorkSessionLockPatternGuardTest`, K16).
 *
 * SYARAT PEMANGGIL: pintu publik dipanggil sebagai transaksi TERLUAR (hanya dari controller; syarat docblock, bukan penjaga kode,
 * pola G-235) dan jangan dari transaksi luar yang sudah membaca (snapshot REPEATABLE READ). TenantContext WAJIB tenant petugas.
 * Kegagalan konkurensi (1213/1205), mis. Admin sedang mengedit `master_statuses`, diserahkan ke pemanggil lewat `ConcurrencyFailure`.
 */
class VendorProposalDecider
{
    /** Batas karakter catatan keputusan petugas (DA-6.9-3; pola Ubah Status). */
    public const NOTE_MAX = 1000;

    public function __construct(protected AssetStatusChanger $changer) {}

    /**
     * Setujui usulan: status aset berubah (juga bila aset masih dalam PO aktif, G-193), usulan menjadi `disetujui`, satu Tindak Lanjut
     * terbuka lahir.
     *
     * @throws VendorProposalException `note_required`, `note_too_long`, `already_decided`, `po_not_active`, `same_status`, `status_unavailable`, `asset_locked`
     */
    public function approve(VendorStatusProposal $proposal, User $by, string $note): VendorStatusProposal
    {
        return $this->decide($proposal, $by, $note, VendorStatusProposalDecision::Disetujui);
    }

    /**
     * Tolak usulan: status aset TIDAK berubah; usulan menjadi `ditolak`, satu Tindak Lanjut terbuka lahir. Selalu boleh sepanjang
     * usulan masih menunggu (juga sesudah PO dibatalkan, m-6).
     *
     * @throws VendorProposalException `note_required`, `note_too_long`, `already_decided`
     */
    public function reject(VendorStatusProposal $proposal, User $by, string $note): VendorStatusProposal
    {
        return $this->decide($proposal, $by, $note, VendorStatusProposalDecision::Ditolak);
    }

    /**
     * Alasan Setujui ditolak (FUNGSI MURNI, tanpa query; satu sumber dengan penulis dan petunjuk layar G10). Urutan mengikuti
     * {@see AssetStatusChanger::change()} setelah `po_not_active`: tujuan hilang/nonaktif/dibuang, sama dengan status sekarang,
     * tujuan milik proses (disamakan dengan `status_unavailable`, DA-6.9-10), status sekarang milik proses (`asset_locked`).
     *
     * @param  Asset  $lockedAsset  baris aset TERKUNCI (penanda PO dibaca dari sini)
     * @param  MasterStatus  $current  status aset sekarang
     * @param  MasterStatus|null  $target  status yang diusulkan (termasuk yang sudah dibuang); null bila barisnya hilang
     */
    public static function approveBlockingReason(VendorStatusProposal $proposal, Asset $lockedAsset, MasterStatus $current, ?MasterStatus $target): ?string
    {
        if ($lockedAsset->active_purchase_order_id !== $proposal->purchase_order_id) {
            return VendorProposalException::REASON_PO_NOT_ACTIVE;
        }

        if ($target === null || ! $target->is_active || $target->trashed()) {
            return VendorProposalException::REASON_STATUS_UNAVAILABLE;
        }

        if ($target->is($current)) {
            return VendorProposalException::REASON_SAME_STATUS;
        }

        if ($target->isOwnedByProcess()) {
            return VendorProposalException::REASON_STATUS_UNAVAILABLE;
        }

        return $current->isOwnedByProcess() ? VendorProposalException::REASON_ASSET_LOCKED : null;
    }

    /**
     * Catatan keputusan: pemeriksaan murni (tanpa query), SEBELUM transaksi.
     *
     * @throws VendorProposalException `note_required`, `note_too_long`
     */
    public static function normalizeNote(string $note): string
    {
        $note = trim($note);

        if ($note === '') {
            throw VendorProposalException::noteRequired();
        }

        if (mb_strlen($note) > self::NOTE_MAX) {
            throw VendorProposalException::noteTooLong(self::NOTE_MAX);
        }

        return $note;
    }

    /**
     * Pengecualian pemutus untuk satu alasan penolakan Setujui.
     */
    private static function rejection(string $reason, string $proposalId): VendorProposalException
    {
        return match ($reason) {
            VendorProposalException::REASON_PO_NOT_ACTIVE => VendorProposalException::poNotActive($proposalId),
            VendorProposalException::REASON_SAME_STATUS => VendorProposalException::sameStatus($proposalId),
            VendorProposalException::REASON_ASSET_LOCKED => VendorProposalException::assetLocked($proposalId),
            default => VendorProposalException::statusUnavailable($proposalId),
        };
    }

    private function decide(VendorStatusProposal $proposal, User $by, string $note, VendorStatusProposalDecision $decision): VendorStatusProposal
    {
        // Langkah 1: tanpa kunci, di luar transaksi. Usulan tenant lain / tidak ada = ModelNotFound.
        $note = self::normalizeNote($note);
        $proposalId = (string) $proposal->getKey();
        $assetId = (string) VendorStatusProposal::query()->findOrFail($proposalId, ['id', 'asset_id'])->asset_id;

        return DB::transaction(function () use ($proposalId, $assetId, $by, $note, $decision): VendorStatusProposal {
            // Langkah 2: aset EKSKLUSIF lewat kunci utama, pernyataan pertama.
            /** @var Asset $asset */
            $asset = Asset::query()->lockForUpdate()->findOrFail($assetId);

            // Langkah 3: usulan EKSKLUSIF lewat kunci utama; keputusan isi-sekali.
            /** @var VendorStatusProposal $locked */
            $locked = VendorStatusProposal::query()->lockForUpdate()->findOrFail($proposalId);

            if ($locked->decision !== VendorStatusProposalDecision::Menunggu || $locked->asset_id !== $assetId) {
                throw VendorProposalException::alreadyDecided($proposalId);
            }

            // Langkah 4: hanya Setujui.
            if ($decision === VendorStatusProposalDecision::Disetujui) {
                $this->applyApproval($locked, $asset, $by, $note);
            }

            // Langkah 5: keputusan, pelaku, waktu, catatan, dan slot dikosongkan dalam satu simpan.
            VendorStatusProposal::unlocking(VendorStatusProposal::GUARDED_COLUMNS, function () use ($locked, $decision, $by, $note): void {
                $locked->forceFill([
                    'decision' => $decision,
                    'pending_asset_id' => null,
                    'decided_by' => $by->getKey(),
                    'decided_at' => CarbonImmutable::now('UTC'),
                    'decision_note' => $note,
                ])->save();
            });

            // Langkah 6: Setujui DAN Tolak masing-masing menerbitkan satu Tindak Lanjut terbuka.
            (new FollowUpItem([
                'vendor_status_proposal_id' => $locked->getKey(),
                'asset_id' => $assetId,
            ]))->save();

            return $locked;
        }, 1);
    }

    /**
     * @throws VendorProposalException
     */
    private function applyApproval(VendorStatusProposal $locked, Asset $asset, User $by, string $note): void
    {
        $current = MasterStatus::withTrashed()->findOrFail($asset->master_status_id);
        $target = MasterStatus::withTrashed()->find($locked->proposed_status_id);
        $reason = self::approveBlockingReason($locked, $asset, $current, $target);

        if ($reason !== null) {
            throw self::rejection($reason, (string) $locked->getKey());
        }

        /** @var MasterStatus $target */
        try {
            $this->changer->applyVendorProposal($asset, $target, $by, (string) $locked->getKey(), $note);
        } catch (AssetStatusException $e) {
            // Savepoint changer sudah rollback; petakan lalu lempar ulang supaya transaksi luar juga rollback. Sampai sini hanya
            // lewat balapan dengan Admin yang mengubah baris status tanpa kunci kita (bacaan status di atas biasa).
            throw self::rejection(match ($e->reason) {
                AssetStatusException::REASON_SAME_STATUS => VendorProposalException::REASON_SAME_STATUS,
                AssetStatusException::REASON_OWNED_BY_PROCESS_SOURCE => VendorProposalException::REASON_ASSET_LOCKED,
                default => VendorProposalException::REASON_STATUS_UNAVAILABLE,
            }, (string) $locked->getKey());
        }
    }
}
