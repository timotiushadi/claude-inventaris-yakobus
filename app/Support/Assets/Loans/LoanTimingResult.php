<?php

namespace App\Support\Assets\Loans;

use App\Enums\LoanState;

/**
 * Hasil penilaian {@see LoanTiming}. `daysOverdue` terisi (paling sedikit 1) hanya
 * saat terlambat; `daysRemaining` terisi (0 = jatuh tempo hari ini) hanya saat masih
 * berjalan. Keduanya null untuk peminjaman yang sudah dikembalikan.
 */
final readonly class LoanTimingResult
{
    public function __construct(
        public LoanState $state,
        public ?int $daysOverdue,
        public ?int $daysRemaining,
    ) {}
}
