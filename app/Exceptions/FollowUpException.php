<?php

namespace App\Exceptions;

use App\Support\FollowUps\FollowUpCloser;
use App\Support\Portal\PortalPaths;
use DomainException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Penolakan penutup Daftar Tindak Lanjut {@see FollowUpCloser} (BR-45, FR-15, checkpoint 6.10a, DA-6.10-6). Dua jenis, keduanya
 * membawa `reason`: {@see self::CONFLICT_REASONS} = keadaan berubah di bawah petugas (302 + toast info, atau JSON 409, bukan 500) dan
 * {@see self::VALIDATION_REASONS} = catatan penutupan tidak sah (422 pada isian `note`). Penjaga model (jalur kode yang salah) tetap
 * melempar {@see VendorProposalException} tanpa `reason`. Pesan Indonesia hanya untuk log dan pengembang; teks pengguna dari
 * `ui.follow_up.*`.
 */
class FollowUpException extends DomainException
{
    /** Tindak Lanjut sudah ditutup (Tutup ganda, dua tab, dua petugas). */
    public const REASON_ALREADY_CLOSED = 'already_closed';

    public const REASON_NOTE_REQUIRED = 'note_required';

    public const REASON_NOTE_TOO_LONG = 'note_too_long';

    /** Penolakan berupa keadaan berubah (302 + toast info). */
    public const CONFLICT_REASONS = [self::REASON_ALREADY_CLOSED];

    /** Penolakan isian (422 pada isian `note`). */
    public const VALIDATION_REASONS = [self::REASON_NOTE_REQUIRED, self::REASON_NOTE_TOO_LONG];

    /**
     * @param  string|null  $reason  salah satu konstanta REASON_*; null bila jalur kode yang salah (tetap dilaporkan sebagai galat)
     */
    public function __construct(string $message, public readonly ?string $reason = null)
    {
        parent::__construct($message);
    }

    public static function alreadyClosed(string $followUpId): self
    {
        return new self("Tindak Lanjut [{$followUpId}] sudah ditutup; penutupan isi-sekali.", self::REASON_ALREADY_CLOSED);
    }

    public static function noteRequired(): self
    {
        return new self('Catatan penutupan wajib diisi.', self::REASON_NOTE_REQUIRED);
    }

    public static function noteTooLong(int $max): self
    {
        return new self("Catatan penutupan melebihi {$max} karakter.", self::REASON_NOTE_TOO_LONG);
    }

    /**
     * Penolakan yang ditangani dengan benar bukan galat: satu baris INFO berisi `reason` saja (tanpa catatan petugas), lalu `true`
     * (pola {@see VendorProposalException::report()}). Tanpa `reason` `false`: tetap tercatat sebagai galat.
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
     * Konflik: JSON 409 `{message, reason}`; Inertia toast info lalu kembali. Catatan tidak sah: galat validasi 422 pada `note`
     * (Inertia: 302 kembali + `errors.note`). Jalur Portal Vendor tidak pernah dirender di sini (6.8b, MAJOR-1 opsi A).
     */
    public function render(Request $request): ?Response
    {
        if (PortalPaths::matches($request) || $this->reason === null) {
            return null;
        }

        $json = $request->expectsJson() && ! $request->header('X-Inertia');

        if (in_array($this->reason, self::VALIDATION_REASONS, true)) {
            $text = __('ui.follow_up.errors.'.$this->reason, ['max' => FollowUpCloser::NOTE_MAX]);

            // JSON: bentuk galat validasi Laravel ditambah `reason` (katalog F20); Inertia: 302 kembali + `errors.note`.
            if ($json) {
                return response()->json(['message' => $text, 'reason' => $this->reason, 'errors' => ['note' => [$text]]], 422);
            }

            return app(ExceptionHandler::class)->render($request, ValidationException::withMessages(['note' => $text]));
        }

        $message = __('ui.follow_up.flash.'.$this->reason);

        if ($json) {
            return response()->json(['message' => $message, 'reason' => $this->reason], 409);
        }

        Inertia::flash('toast', ['type' => 'info', 'message' => $message]);

        return back();
    }
}
