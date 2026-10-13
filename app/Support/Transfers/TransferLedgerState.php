<?php

namespace App\Support\Transfers;

use App\Enums\InterTenantTransferStatus;
use App\Enums\InterTenantTransferType;
use App\Models\AssetLoan;
use App\Models\Builders\InterTenantTransferBuilder;
use App\Models\InterTenantTransfer;

/**
 * Rumus TUNGGAL "Tertahan" untuk Pinjam (ADR-0012 butir 7, G-157, checkpoint 5.5a).
 * Tertahan adalah tampilan TURUNAN, tidak pernah disimpan sebagai status: Buku dan
 * peminjaman tidak cocok, yaitu
 *
 *  - Buku `berjalan` padahal peminjaman sudah ditutup (pengembalian tidak sampai ke Buku), atau
 *  - Buku `selesai` padahal peminjaman masih terbuka.
 *
 * Keterlambatan BUKAN Tertahan (peminjaman terbuka yang lewat rencana kembali tetap
 * `berjalan` dan cocok).
 *
 * Hibah (checkpoint 5.6a, keputusan pemilik 12 Okt 2026, C37, G-171 butir 6): Tertahan = status
 * `ditutup_di_asal` DAN draf penerima terbuka (`to_draft_id` terisi) DAN belum `selesai`
 * ({@see self::GRANT_EXPECTS_FINALIZATION}); langkah yang belum selesai = `terbit_di_tujuan`.
 * Kondisi "Dalam Proses Hibah Antar Tenant" memakai rumus tunggal lain
 * ({@see self::inGrantProcess()}): hibah yang BUKAN {@see self::GRANT_FINISHED}.
 *
 * Dua bentuk dari SATU rumus, sepola `LoanTiming::evaluate()` dan
 * `AssetLoanBuilder::overdue()`: per baris di {@see self::isHeld()} dan per kueri di
 * {@see InterTenantTransferBuilder::held()}. Jangan menulis rumus ketiga, juga tidak
 * di klien; test membandingkan keduanya untuk setiap kombinasi.
 */
final class TransferLedgerState
{
    /**
     * Status Buku yang berarti "peminjaman seharusnya masih terbuka".
     *
     * @var list<InterTenantTransferStatus>
     */
    public const EXPECTS_OPEN_LOAN = [InterTenantTransferStatus::Berjalan];

    /**
     * Status Buku yang berarti "peminjaman seharusnya sudah ditutup".
     *
     * @var list<InterTenantTransferStatus>
     */
    public const EXPECTS_CLOSED_LOAN = [InterTenantTransferStatus::Selesai];

    /**
     * Status akhir Hibah: di luar itu hibah masih "Dalam Proses" (G-171 butir 3). SQL literal kolom
     * turunan `inter_tenant_transfers.open_grant_asset_id` (migrasi 2026_10_12_151510) HARUS sama;
     * test membandingkannya.
     *
     * @var list<InterTenantTransferStatus>
     */
    public const GRANT_FINISHED = [InterTenantTransferStatus::Selesai, InterTenantTransferStatus::Dibatalkan];

    /**
     * Status Hibah yang, bila draf penerima sudah dibuka, berarti Tertahan (Ditutup di Asal, belum Selesai).
     *
     * @var list<InterTenantTransferStatus>
     */
    public const GRANT_EXPECTS_FINALIZATION = [InterTenantTransferStatus::DitutupDiAsal];

    /**
     * Kondisi "Dalam Proses Hibah Antar Tenant": hibah yang bukan `selesai` dan bukan `dibatalkan`.
     * Padanan per kueri: {@see InterTenantTransferBuilder::inGrantProcess()}.
     */
    public static function inGrantProcess(InterTenantTransferType $type, InterTenantTransferStatus $status): bool
    {
        return $type === InterTenantTransferType::Hibah && ! in_array($status, self::GRANT_FINISHED, true);
    }

    /**
     * @param  bool|null  $loanIsOpen  true bila peminjamannya masih terbuka, false bila sudah
     *                                 ditutup, null bila tidak ada peminjaman terkait
     * @param  bool  $hasOpenDraft  hanya untuk Hibah: draf penerima sudah dibuka (`to_draft_id` terisi)
     */
    public static function isHeld(InterTenantTransferType $type, InterTenantTransferStatus $status, ?bool $loanIsOpen, bool $hasOpenDraft = false): bool
    {
        if ($type === InterTenantTransferType::Hibah) {
            return $hasOpenDraft && in_array($status, self::GRANT_EXPECTS_FINALIZATION, true);
        }

        if ($loanIsOpen === null) {
            return false;
        }

        if ($loanIsOpen) {
            return in_array($status, self::EXPECTS_CLOSED_LOAN, true);
        }

        return in_array($status, self::EXPECTS_OPEN_LOAN, true);
    }

    /**
     * Langkah Buku yang BELUM selesai pada baris Tertahan (P3, 5.5b), dari konstanta yang sama
     * dengan {@see self::isHeld()}: Buku `berjalan` padahal peminjaman sudah ditutup berarti
     * langkah `dikembalikan` belum tercatat; Buku `selesai` padahal peminjaman masih terbuka
     * berarti peminjaman masih `berjalan`. Hanya bermakna untuk baris yang Tertahan; null selain itu.
     */
    public static function heldStep(InterTenantTransferStatus $status, InterTenantTransferType $type): ?InterTenantTransferStatus
    {
        if ($type === InterTenantTransferType::Hibah) {
            return in_array($status, self::GRANT_EXPECTS_FINALIZATION, true) ? InterTenantTransferStatus::TerbitDiTujuan : null;
        }

        return match (true) {
            in_array($status, self::EXPECTS_OPEN_LOAN, true) => InterTenantTransferStatus::Dikembalikan,
            in_array($status, self::EXPECTS_CLOSED_LOAN, true) => InterTenantTransferStatus::Berjalan,
            default => null,
        };
    }

    /**
     * Padanan per baris dari {@see InterTenantTransferBuilder::held()}; peminjaman
     * dibaca tanpa scope tenant (hanya untuk menurunkan satu boolean "peminjaman masih
     * terbuka", tidak pernah dikirim ke layar). Ini DAN `held()` adalah SATU-SATUNYA pembacaan
     * `asset_loans` tanpa scope tenant (G-167); jangan diperluas.
     *
     * Satu query per baris: JANGAN dipakai untuk daftar. Layar daftar (5.5b) memakai
     * `InterTenantTransferBuilder::held()` (subquery) atau kolom turunan dari kueri yang sama.
     */
    public static function isRowHeld(InterTenantTransfer $transfer): bool
    {
        if ($transfer->type === InterTenantTransferType::Hibah) {
            return self::isHeld($transfer->type, $transfer->status, null, $transfer->to_draft_id !== null);
        }

        if ($transfer->asset_loan_id === null) {
            return false;
        }

        $actualReturnDate = AssetLoan::query()->withoutGlobalScopes()
            ->whereKey($transfer->asset_loan_id)->toBase()->first(['actual_return_date']);

        return self::isHeld(
            $transfer->type,
            $transfer->status,
            $actualReturnDate === null ? null : $actualReturnDate->actual_return_date === null,
        );
    }
}
