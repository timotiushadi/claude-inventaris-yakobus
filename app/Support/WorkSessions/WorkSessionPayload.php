<?php

namespace App\Support\WorkSessions;

use App\Models\WorkSession;
use Carbon\CarbonInterface;

/**
 * Bentuk Sesi Kerja Vendor untuk layar petugas dan jawaban JSON rute 6.7a (ADR-0013 butir 14, 15, checkpoint 6.7a). DAFTAR
 * PUTIH berupa array literal: TANPA `token_hash`, `tenant_id`, `purchase_order_id`, `open_purchase_order_id`, id pengguna
 * (pembuka, penerbit, penutup), dan token. Keadaan batas waktu (`state`, `deadline_date`, `days_remaining`) selalu dari
 * {@see WorkSessionTiming} dengan `$now` yang DIBEKUKAN SEKALI oleh pemanggil, tidak pernah dihitung ulang di sini.
 */
final class WorkSessionPayload
{
    /**
     * @return array{id: string, spk_number: string, session_date: string|null, state: string, deadline_date: string, days_remaining: int|null, opened_at: string, first_work_at: string|null, closed_at: string|null, closed_reason: string|null}
     */
    public static function for(WorkSession $session, CarbonInterface $now): array
    {
        $timing = WorkSessionTiming::evaluate($session, $now);

        return [
            'id' => $session->id,
            'spk_number' => $session->spk_number,
            'session_date' => $session->session_date?->format('Y-m-d'),
            'state' => $timing->state->value,
            'deadline_date' => $timing->deadlineDate,
            'days_remaining' => $timing->daysRemaining,
            'opened_at' => $session->created_at->utc()->toIso8601String(),
            'first_work_at' => $session->first_work_at?->utc()->toIso8601String(),
            'closed_at' => $session->closed_at?->utc()->toIso8601String(),
            'closed_reason' => $session->closed_reason?->value,
        ];
    }
}
