<?php

namespace App\Support\WorkSessions;

use App\Models\WorkSession;
use App\Support\VendorWork\VendorWorkCrosscheck;

/**
 * Hasil Kirim (checkpoint 6.8a, ADR-0013 butir 19, Q-6.8-4): sesi yang sudah ditutup `dikirim` dan ringkasan silang pekerjaan
 * yang dibaca dari snapshot yang SAMA dengan yang dipakai memeriksa syarat Kirim ({@see VendorWorkCrosscheck}).
 */
final readonly class WorkSessionSubmitResult
{
    /**
     * @param  array{items_total: int, finished_total: int, finished_in_session: int, in_progress: int, not_started: int, unrepairable_count: int, incomplete: list<string>, matches_po: bool}  $crosscheck
     */
    public function __construct(public WorkSession $session, public array $crosscheck) {}
}
