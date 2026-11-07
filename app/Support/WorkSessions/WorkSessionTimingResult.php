<?php

namespace App\Support\WorkSessions;

use App\Enums\WorkSessionState;

/**
 * Hasil {@see WorkSessionTiming::evaluate()}: keadaan sesi pada saat dibaca (ADR-0013 butir 5).
 *
 * `daysRemaining`: hari kalender WIB sampai batas (positif selama terbuka, 0 bila sudah lewat batas, null bila sudah
 * ditutup). `ageDays`: hari sejak tanggal jangkar. `anchor`: 'first_work' bila jangkarnya `first_work_at`, 'opened'
 * bila belum ada pengerjaan (jangkar `created_at`).
 */
final readonly class WorkSessionTimingResult
{
    public function __construct(
        public WorkSessionState $state,
        public string $deadlineDate,
        public ?int $daysRemaining,
        public int $ageDays,
        public string $anchor,
    ) {}
}
