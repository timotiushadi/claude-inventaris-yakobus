<?php

namespace App\Exceptions;

use App\Support\Portal\PortalPaths;
use App\Support\VendorProposals\VendorProposalDecider;
use DomainException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pengecualian usulan status vendor dan Tindak Lanjut (ADR-0013 butir 14-19, BR-43, BR-45, checkpoint 6.9a). Dua jenis:
 *  - Penjaga model (tanpa `reason`): jalur kode yang salah (penulis keliru, bukan keadaan pengguna); tetap tercatat sebagai galat.
 *  - Penolakan pemutus `VendorProposalDecider` (dengan `reason`): {@see self::CONFLICT_REASONS} = data usang atau keadaan berubah
 *    (302 + toast info di 6.9b, bukan 500) dan {@see self::VALIDATION_REASONS} = catatan keputusan tidak sah (422 pada isian `note`).
 * Penolakan sisi VENDOR (`proposal_pending`, `proposal_limit`, ...) lewat {@see VendorWorkException}. Pesan Indonesia, hanya untuk log
 * dan pengembang; teks pengguna dipetakan lapisan layar (6.9b).
 */
class VendorProposalException extends DomainException
{
    /** Usulan sudah diputuskan (Setujui ganda, Setujui lalu Tolak, dst.). */
    public const REASON_ALREADY_DECIDED = 'already_decided';

    /** Setujui ditolak: aset tidak lagi berpenanda PO usulan (PO Dibatalkan/Ditutup/Selesai atau aset keluar dari PO). */
    public const REASON_PO_NOT_ACTIVE = 'po_not_active';

    /** Setujui ditolak: status tujuan sama dengan status aset sekarang. */
    public const REASON_SAME_STATUS = 'same_status';

    /** Setujui ditolak: status tujuan nonaktif, dibuang, atau milik proses (DA-6.9-8, DA-6.9-10). */
    public const REASON_STATUS_UNAVAILABLE = 'status_unavailable';

    /** Setujui ditolak: aset sedang berstatus milik proses resminya (BR-165). */
    public const REASON_ASSET_LOCKED = 'asset_locked';

    public const REASON_NOTE_REQUIRED = 'note_required';

    public const REASON_NOTE_TOO_LONG = 'note_too_long';

    /** Penolakan berupa keadaan berubah (302 + toast info di 6.9b). */
    public const CONFLICT_REASONS = [
        self::REASON_ALREADY_DECIDED,
        self::REASON_PO_NOT_ACTIVE,
        self::REASON_SAME_STATUS,
        self::REASON_STATUS_UNAVAILABLE,
        self::REASON_ASSET_LOCKED,
    ];

    /** Penolakan isian (422 pada isian `note`). */
    public const VALIDATION_REASONS = [self::REASON_NOTE_REQUIRED, self::REASON_NOTE_TOO_LONG];

    /**
     * @param  string|null  $reason  salah satu konstanta REASON_*; null bila jalur kode yang salah (penjaga model)
     */
    public function __construct(string $message, public readonly ?string $reason = null)
    {
        parent::__construct($message);
    }

    public static function alreadyDecided(string $proposalId): self
    {
        return new self("Usulan [{$proposalId}] sudah diputuskan; keputusan isi-sekali.", self::REASON_ALREADY_DECIDED);
    }

    public static function poNotActive(string $proposalId): self
    {
        return new self("Setujui usulan [{$proposalId}] ditolak: aset tidak lagi berpenanda PO usulan itu (Tolak tetap boleh).", self::REASON_PO_NOT_ACTIVE);
    }

    public static function sameStatus(string $proposalId): self
    {
        return new self("Setujui usulan [{$proposalId}] ditolak: status tujuan sama dengan status aset sekarang.", self::REASON_SAME_STATUS);
    }

    public static function statusUnavailable(string $proposalId): self
    {
        return new self("Setujui usulan [{$proposalId}] ditolak: status tujuan nonaktif, dibuang, atau milik proses.", self::REASON_STATUS_UNAVAILABLE);
    }

    public static function assetLocked(string $proposalId): self
    {
        return new self("Setujui usulan [{$proposalId}] ditolak: aset sedang berstatus milik proses resminya (BR-165).", self::REASON_ASSET_LOCKED);
    }

    public static function noteRequired(): self
    {
        return new self('Catatan keputusan wajib diisi.', self::REASON_NOTE_REQUIRED);
    }

    public static function noteTooLong(int $max): self
    {
        return new self("Catatan keputusan melebihi {$max} karakter.", self::REASON_NOTE_TOO_LONG);
    }

    public static function followUpAssetMismatch(): self
    {
        return new self('Aset Tindak Lanjut harus sama dengan aset usulan yang melahirkannya.');
    }

    public static function tenantMismatch(): self
    {
        return new self('Tenant usulan/Tindak Lanjut harus sama dengan tenant PO, aset, baris kerja, dan sesi (ADR-0001).');
    }

    public static function relationMismatch(): self
    {
        return new self('Usulan harus menunjuk baris kerja yang milik PO dan aset yang sama, dari sesi PO yang sama.');
    }

    public static function notPending(): self
    {
        return new self('Usulan baru harus lahir berstatus menunggu dengan slot pending_asset_id = asset_id dan tanpa kolom keputusan.');
    }

    public static function definitionImmutable(string $column): self
    {
        return new self("Kolom [{$column}] tidak dapat diubah setelah baris dibuat.");
    }

    public static function guardedColumn(string $column): self
    {
        return new self("Kolom [{$column}] hanya boleh berubah lewat penulis resminya di dalam unlocking() (ADR-0013 butir 18).");
    }

    public static function unknownUnlockColumn(string $column): self
    {
        return new self("Kolom [{$column}] bukan kolom terjaga; tidak dapat dibuka.");
    }

    public static function invalidTransition(string $detail): self
    {
        return new self("Perubahan keputusan usulan tidak sah: {$detail}.");
    }

    public static function proposalNotDecided(): self
    {
        return new self('Tindak Lanjut hanya lahir dari usulan yang sudah diputuskan (disetujui atau ditolak).');
    }

    public static function followUpNotOpen(): self
    {
        return new self('Tindak Lanjut baru harus lahir berstatus terbuka tanpa kolom penutupan.');
    }

    public static function followUpInvalidClose(): self
    {
        return new self('Penutupan Tindak Lanjut hanya terbuka -> ditutup, dengan pelaku, waktu, dan catatan penutupan bersama.');
    }

    public static function cannotDelete(): self
    {
        return new self('Usulan status vendor dan Tindak Lanjut tidak pernah dihapus (S-04).');
    }

    public static function bulkWriteRejected(): self
    {
        return new self('Ubah/hapus massal usulan status vendor dan Tindak Lanjut ditolak; ubah lewat instans model di dalam unlocking().');
    }

    /**
     * Penolakan yang ditangani dengan benar bukan galat (6.9b-2, pola {@see PurchaseOrderException}): satu baris INFO berisi `reason`
     * saja (tanpa catatan petugas atau vendor), lalu `true`. Tanpa `reason` (penjaga model) `false` supaya tetap tercatat sebagai galat.
     */
    public function report(): bool
    {
        if ($this->reason === null) {
            return false;
        }

        Log::info($this->getMessage(), ['reason' => $this->reason]);

        return true;
    }

    /**
     * Konflik (keadaan berubah di bawah petugas): JSON 409 `{message, reason}`; Inertia toast info lalu kembali. Catatan keputusan
     * tidak sah: galat validasi 422 pada isian `note` (Inertia: 302 kembali + `errors.note`). Tanpa `reason` tidak dirender khusus.
     */
    public function render(Request $request): ?Response
    {
        // Jalur Portal Vendor (6.8b, MAJOR-1 opsi A): tidak pernah merender dirinya di portal; `PortalErrorRenderer` menjawab 500.
        if (PortalPaths::matches($request)) {
            return null;
        }

        if ($this->reason === null) {
            return null;
        }

        if (in_array($this->reason, self::VALIDATION_REASONS, true)) {
            return app(ExceptionHandler::class)->render($request, ValidationException::withMessages([
                'note' => __('ui.status_proposal.errors.'.$this->reason, ['max' => VendorProposalDecider::NOTE_MAX]),
            ]));
        }

        $message = __('ui.status_proposal.flash.'.$this->reason);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['message' => $message, 'reason' => $this->reason], 409);
        }

        Inertia::flash('toast', ['type' => 'info', 'message' => $message]);

        return back();
    }
}
