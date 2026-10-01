<?php

namespace App\Support\Assets\ChildItems;

use App\Enums\DueState;
use App\Support\Assets\FiscalCalendar;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Menilai keadaan tenggat Item Anak Tipe A (BR-35), checkpoint 4.5a: aman,
 * mendekati, atau lewat. Fungsi murni, tanpa database.
 *
 * "Hari ini" dihitung di zona WIB ({@see FiscalCalendar::TIMEZONE});
 * aplikasi berjalan di UTC, jadi pukul 18:00 UTC sudah hari berikutnya di WIB.
 * Yang dibandingkan hanya tanggal, bukan jam.
 */
final class DueStatus
{
    /**
     * Batas "mendekati": tenggat dalam sekian hari ke depan (termasuk hari
     * ini). Satu konstanta supaya mudah dijadikan pengaturan di Fase 10.
     */
    public const WARNING_DAYS = 30;

    /**
     * Tenggat aktif: tenggat periode berjalan selama belum dibayar, setelah
     * dibayar tenggat berikutnya. Satu definisi untuk model dan layar.
     */
    public function activeDueDate(?CarbonInterface $dueDate, ?CarbonInterface $paidDate, ?CarbonInterface $nextDueDate): ?CarbonInterface
    {
        return $paidDate === null ? $dueDate : $nextDueDate;
    }

    public function evaluate(?CarbonInterface $activeDue, ?CarbonInterface $now = null): DueEvaluation
    {
        if ($activeDue === null) {
            return new DueEvaluation(DueState::None, null);
        }

        $reference = $now ?? CarbonImmutable::now();
        $today = CarbonImmutable::createFromFormat(
            'Y-m-d',
            CarbonImmutable::instance($reference)->setTimezone(FiscalCalendar::TIMEZONE)->format('Y-m-d'),
            'UTC',
        )->startOfDay();
        $due = CarbonImmutable::createFromFormat('Y-m-d', $activeDue->format('Y-m-d'), 'UTC')->startOfDay();

        $days = (int) $today->diffInDays($due, false);

        $state = match (true) {
            $days < 0 => DueState::Overdue,
            $days <= self::WARNING_DAYS => DueState::Approaching,
            default => DueState::Normal,
        };

        return new DueEvaluation($state, $days);
    }
}
