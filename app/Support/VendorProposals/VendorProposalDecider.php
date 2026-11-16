<?php

namespace App\Support\VendorProposals;

use App\Contracts\PurchaseOrders\PendingProposalRejector;
use App\Enums\VendorProposalAutoRejection;
use App\Enums\VendorStatusProposalDecision;
use App\Exceptions\AssetStatusException;
use App\Exceptions\VendorProposalException;
use App\Models\Asset;
use App\Models\FollowUpItem;
use App\Models\MasterStatus;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\VendorStatusProposal;
use App\Support\Assets\AssetStatusChanger;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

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
 * Tolak = urutan yang sama tanpa langkah 4.
 *
 * PENOLAKAN OTOMATIS (6.9b-1, {@see self::rejectPendingForEndedOrder()}): dipanggil `PurchaseOrderLifecycle` di dalam transaksi Batal,
 * SESUDAH semua aset PO, PO, dan baris PO terkunci dan SEBELUM sesi kerja. Aset TIDAK dikunci lagi di sana; usulan dicari dengan SATU
 * bacaan biasa lalu dikunci lewat kunci utama terurut `SORT_STRING`, lalu langkah 5-6 yang sama (kolom `auto_rejection` terisi).
 * Tanpa siklus lawan pemutus: keduanya mengunci aset sebelum usulan. Pemutus tidak mengunci Mitra, PO, sesi, maupun baris status (bacaan status biasa;
 * INSERT riwayat dan Tindak Lanjut memasang kunci BERSAMA lewat kunci asing pada `master_statuses`, `users`, `tenants`).
 * DILARANG `where('asset_id'|'pending_asset_id'|'purchase_order_id'|'vendor_work_item_id')->lockForUpdate()` (dijaga
 * `WorkSessionLockPatternGuardTest`, K16).
 *
 * SYARAT PEMANGGIL: pintu publik dipanggil sebagai transaksi TERLUAR (hanya dari controller; syarat docblock, bukan penjaga kode,
 * pola G-235) dan jangan dari transaksi luar yang sudah membaca (snapshot REPEATABLE READ). TenantContext WAJIB tenant petugas.
 * Kegagalan konkurensi (1213/1205), mis. Admin sedang mengedit `master_statuses`, diserahkan ke pemanggil lewat `ConcurrencyFailure`.
 */
class VendorProposalDecider implements PendingProposalRejector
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
     * Tolak usulan: status aset TIDAK berubah; usulan menjadi `ditolak`, satu Tindak Lanjut terbuka lahir. Boleh sepanjang usulan
     * masih menunggu. Sejak 6.9b-1 usulan milik PO yang dibatalkan sudah DITOLAK OTOMATIS di transaksi Batal (menolak lagi =
     * `already_decided`); hanya data lama (penanda PO lepas tanpa penolakan) yang sampai di sini sebagai `menunggu`.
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

            // Langkah 5-6: keputusan + Tindak Lanjut (dipakai bersama jalur penolakan otomatis).
            $this->writeDecision($locked, $decision, $by, $note, null);

            return $locked;
        }, 1);
    }

    /**
     * Tolak SEMUA usulan menunggu milik PO yang berakhir (Batal; kelak Ditutup 6.11), kontrak {@see PendingProposalRejector}.
     * Dipanggil `PurchaseOrderLifecycle::guardTransition()` di dalam transaksi Batal, sesudah aset PO eksklusif, PO, dan baris PO
     * terkunci, sebelum sesi kerja. Tidak mengunci aset/PO/sesi/status. Usulan dicari dengan SATU bacaan biasa (tanpa kunci rentang:
     * `where purchase_order_id ... lockForUpdate` memasang gap lock di `vsp_po_created_idx` dan menahan Usul PO lain, K16/M146),
     * lalu tiap usulan dikunci lewat KUNCI UTAMA terurut `id` huruf kecil `SORT_STRING`; yang sudah final dilewati.
     * Pelaku (`decided_by`) = pembatal dan catatan = alasan pembatalan (Q-B4); tiap usulan menerbitkan satu Tindak Lanjut (Q-B1).
     *
     * @param  array<string, Asset>  $lockedAssets  aset PO terkunci eksklusif oleh pemanggil, kunci = id huruf kecil
     * @return int jumlah usulan yang ditolak
     *
     * @throws VendorProposalException `note_required`, `note_too_long`
     * @throws LogicException di luar transaksi, konteks tenant bukan tenant PO, atau usulan menunjuk PO/aset yang tidak terkunci
     */
    public function rejectPendingForEndedOrder(PurchaseOrder $lockedOrder, array $lockedAssets, VendorProposalAutoRejection $why, User $by, string $note): int
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Penolakan otomatis usulan status hanya di dalam transaksi pemanggil (Batal PO).');
        }

        if (app(TenantContext::class)->idOrNull() !== $lockedOrder->tenant_id) {
            throw new LogicException('Penolakan otomatis usulan status hanya dalam konteks tenant PO.');
        }

        // Catatan diperiksa PALING AWAL, juga bila tidak ada usulan (keputusan review 6.9b-1): Batal tanpa alasan gagal keras.
        $note = self::normalizeNote($note);

        // Bacaan biasa tanpa kunci: hanya untuk tahu usulan mana yang dikunci (id => id aset).
        /** @var array<string, string> $pending */
        $pending = VendorStatusProposal::query()
            ->where('purchase_order_id', $lockedOrder->getKey())
            ->where('decision', VendorStatusProposalDecision::Menunggu->value)
            ->pluck('asset_id', 'id')
            ->all();

        if ($pending === []) {
            return 0;
        }

        $ids = array_map('strval', array_keys($pending));
        sort($ids, SORT_STRING);
        $rejected = 0;

        foreach ($ids as $proposalId) {
            $locked = VendorStatusProposal::query()->lockForUpdate()->find($proposalId);

            if ($locked === null || $locked->decision !== VendorStatusProposalDecision::Menunggu) {
                continue;
            }

            if ($locked->purchase_order_id !== (string) $lockedOrder->getKey() || ! array_key_exists(strtolower($locked->asset_id), $lockedAssets)) {
                throw new LogicException('Usulan menunjuk PO atau aset yang tidak terkunci pemanggil; mengunci usulan itu melanggar urutan kunci (ADR-0013 butir 18).');
            }

            $this->writeDecision($locked, VendorStatusProposalDecision::Ditolak, $by, $note, $why);
            $rejected++;
        }

        return $rejected;
    }

    /**
     * Langkah 5-6 yang dipakai bersama: keputusan, pelaku, waktu, catatan, slot dikosongkan, dan `auto_rejection` (null untuk
     * keputusan petugas) dalam satu simpan, lalu SATU Tindak Lanjut terbuka. Usulan WAJIB sudah terkunci pemanggil.
     */
    private function writeDecision(VendorStatusProposal $locked, VendorStatusProposalDecision $decision, User $by, string $note, ?VendorProposalAutoRejection $auto): void
    {
        VendorStatusProposal::unlocking(VendorStatusProposal::GUARDED_COLUMNS, function () use ($locked, $decision, $by, $note, $auto): void {
            $locked->forceFill([
                'decision' => $decision,
                'pending_asset_id' => null,
                'decided_by' => $by->getKey(),
                'decided_at' => CarbonImmutable::now('UTC'),
                'decision_note' => $note,
                'auto_rejection' => $auto,
            ])->save();
        });

        // Setujui, Tolak, DAN penolakan otomatis masing-masing menerbitkan satu Tindak Lanjut terbuka (FR-15, Q-B1).
        (new FollowUpItem([
            'vendor_status_proposal_id' => $locked->getKey(),
            'asset_id' => $locked->asset_id,
        ]))->save();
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
