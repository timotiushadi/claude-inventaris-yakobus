<?php

namespace App\Exceptions;

use App\Enums\InterTenantTransferSide;
use App\Enums\InterTenantTransferStatus;
use App\Enums\InterTenantTransferType;
use DomainException;
use Illuminate\Support\Facades\Log;

/**
 * Penolakan penulisan Buku Perpindahan Antar Tenant (BR-175, DD-50, ADR-0012),
 * checkpoint 5.5a.
 *
 * Hampir semuanya penjaga cacat pemrograman (kolom terkunci diubah, hapus, tenant
 * asal bukan tenant aktif, penulisan di luar transaksi): tanpa `reason`, tidak
 * dirender khusus, dan tercatat sebagai galat biasa. Satu-satunya penolakan yang
 * ditangani dengan benar adalah `already_recorded` (UNIQUE `asset_loan_id`: satu
 * peminjaman paling banyak satu baris Buku); ia dicatat tingkat INFO, bukan galat.
 * Belum ada layar yang merendernya (checkpoint 5.5b); pesan (Indonesia) hanya untuk
 * log dan pengembang, jangan ditampilkan ke pengguna (ADR-0010).
 */
class InterTenantTransferException extends DomainException
{
    public const REASON_ALREADY_RECORDED = 'already_recorded';

    /**
     * @param  string|null  $reason  salah satu konstanta REASON_*; null bila cacat pemrograman
     */
    public function __construct(
        string $message,
        public readonly ?string $reason = null,
        public readonly ?string $loanId = null,
    ) {
        parent::__construct($message);
    }

    public static function alreadyRecorded(string $loanId): self
    {
        return new self("Peminjaman [{$loanId}] sudah punya baris Buku Perpindahan; satu peminjaman paling banyak satu baris (ADR-0012).", self::REASON_ALREADY_RECORDED, $loanId);
    }

    public static function sameTenant(): self
    {
        return new self('Tenant asal dan tenant tujuan Buku Perpindahan harus berbeda (ADR-0012).');
    }

    public static function fromTenantIsNotActive(): self
    {
        return new self('Tenant asal catatan Buku harus tenant aktif saat dicatat; penulisan mengatasnamakan tenant lain ditolak (ADR-0001, ADR-0012 butir 5).');
    }

    public static function guardedColumn(string $column): self
    {
        return new self("Kolom [{$column}] Buku Perpindahan hanya boleh berubah lewat InterTenantTransferLedger (ADR-0012 butir 6).");
    }

    public static function identityImmutable(string $column): self
    {
        return new self("Kolom [{$column}] Buku Perpindahan tidak dapat diubah setelah dicatat (BR-20).");
    }

    public static function unknownUnlockColumn(string $column): self
    {
        return new self("Kolom [{$column}] bukan kolom Buku Perpindahan yang boleh dibuka.");
    }

    public static function noColumnChanged(): self
    {
        return new self('Pembaruan Buku Perpindahan tanpa kolom yang dibuka ditolak (termasuk touch).');
    }

    public static function cannotDelete(): self
    {
        return new self('Catatan Buku Perpindahan tidak dapat dihapus (BR-20); catatan hanya-tambah.');
    }

    public static function bulkWriteRejected(): self
    {
        return new self('Ubah/hapus massal Buku Perpindahan ditolak; gunakan InterTenantTransferLedger.');
    }

    public static function notInTransaction(): self
    {
        return new self('InterTenantTransferLedger harus dipanggil di dalam transaksi pemanggil (ADR-0012 butir 8).');
    }

    public static function notALoanRow(): self
    {
        return new self('Operasi Pinjam dipanggil pada baris Buku yang bukan Pinjam atau tanpa peminjaman.');
    }

    public static function notAParty(): self
    {
        return new self('Tenant aktif bukan tenant asal maupun tujuan catatan Buku ini; penulisan ditolak (ADR-0001, ADR-0012 butir 5).');
    }

    public static function columnNotWritableBySide(string $column, InterTenantTransferSide $side): self
    {
        return new self("Kolom [{$column}] Buku Perpindahan tidak boleh diubah oleh sisi {$side->value} untuk jenis dan tahap ini (ADR-0012, G-171).");
    }

    public static function statusNotWritableBySide(InterTenantTransferStatus $status, InterTenantTransferSide $side): self
    {
        return new self("Status [{$status->value}] bukan langkah milik sisi {$side->value}; penulisnya sisi lawan (ADR-0012, G-171).");
    }

    public static function invalidTransition(InterTenantTransferStatus $from, InterTenantTransferStatus $to): self
    {
        return new self("Peralihan status Buku dari [{$from->value}] ke [{$to->value}] tidak ada di peta transisi (G-171).");
    }

    public static function terminalRecord(InterTenantTransferStatus $status): self
    {
        return new self("Catatan Buku berstatus akhir [{$status->value}] tidak dapat diubah lagi (BR-20).");
    }

    /**
     * Pelanggaran invarian hibah di penjaga model (mis. BA final tanpa nomor, batal tanpa alasan).
     */
    public static function grantRuleViolated(string $rule): self
    {
        return new self("Aturan hibah di Buku Perpindahan dilanggar: {$rule} (ADR-0012, G-171).");
    }

    public static function parentNotVisible(): self
    {
        return new self('Catatan induk Buku Perpindahan tidak terlihat oleh tenant aktif; langkah atau potret nilai ditolak.');
    }

    public static function childTenantsMismatch(): self
    {
        return new self('Tenant asal/tujuan langkah atau potret nilai harus sama dengan catatan induknya (ADR-0012 butir 5).');
    }

    public static function stepNotForType(InterTenantTransferStatus $step, InterTenantTransferType $type): self
    {
        return new self("Langkah [{$step->value}] bukan bagian dari alur jenis [{$type->value}] (G-171).");
    }

    public static function stepWrongSide(InterTenantTransferStatus $step, InterTenantTransferSide $expected): self
    {
        return new self("Langkah [{$step->value}] hanya boleh ditulis tenant sisi {$expected->value} (G-171).");
    }

    public static function valuationNotForGrant(): self
    {
        return new self('Potret nilai hanya untuk catatan Buku jenis Hibah (G-172).');
    }

    /**
     * Penolakan yang ditangani dengan benar bukan galat: tercatat INFO, lalu `true`
     * ("sudah ditangani"). Tanpa `reason` `false` dikembalikan agar tetap tercatat
     * sebagai galat.
     */
    public function report(): bool
    {
        if ($this->reason === null) {
            return false;
        }

        Log::info($this->getMessage(), ['reason' => $this->reason, 'loan_id' => $this->loanId]);

        return true;
    }
}
