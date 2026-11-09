<?php

namespace App\Support\WorkSessions;

use App\Enums\WorkSessionCloseReason;

/**
 * Hasil {@see WorkSessionManager::signIn()} (ADR-0013 butir 8, 9; checkpoint 6.7b).
 *
 *  - SignedIn: sidik cocok, sesi terbuka menurut rumus, PO Terbit/Dalam Pengerjaan; event `signed_in` sudah ditulis.
 *  - Invalid: sidik berbeda (token lama sesudah Terbitkan Ulang), PO bukan Terbit/Dalam Pengerjaan, atau sesi tak terlihat.
 *  - Closed: sesi sudah ditutup (atau baru saja ditulis `otomatis`); `reason` dan `anchor` ('first_work' | 'opened')
 *    memilih varian SCR-H07.
 */
final readonly class WorkSessionSignInResult
{
    private function __construct(
        public bool $signedIn,
        public bool $closed,
        public ?WorkSessionCloseReason $reason,
        public ?string $anchor,
    ) {}

    public static function signedIn(): self
    {
        return new self(true, false, null, null);
    }

    public static function invalid(): self
    {
        return new self(false, false, null, null);
    }

    public static function closed(WorkSessionCloseReason $reason, string $anchor): self
    {
        return new self(false, true, $reason, $anchor);
    }
}
