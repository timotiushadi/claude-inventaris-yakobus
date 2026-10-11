<?php

namespace App\Support\Assets\Loans;

use App\Enums\LoanState;
use App\Models\AssetLoan;
use App\Models\Builders\AssetLoanBuilder;
use App\Support\Assets\FiscalCalendar;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Menilai keadaan peminjaman (BR-131, BR-135, G-85), checkpoint 5.4b. Fungsi murni,
 * tanpa database. Terlambat = hari ini WIB melewati tanggal rencana kembali DAN belum
 * dikembalikan; rencana kembali sama dengan hari ini BUKAN terlambat (jatuh tempo hari
 * ini). Kembarannya di sisi kueri adalah {@see AssetLoanBuilder::overdue()}
 * (`planned_return_date < hari ini WIB`); kesepakatan keduanya diuji.
 *
 * Yang dibandingkan hanya tanggal kalender, dibuat ulang dari string `Y-m-d` sebagai
 * tengah malam UTC di KEDUA sisi. Jangan membandingkan cast `immutable_date` (tengah
 * malam UTC) dengan `FiscalCalendar::today()` (tengah malam WIB): selisih tujuh jam
 * menggeser hari. Pola sama dengan `DueStatus::evaluate()`.
 */
final class LoanTiming
{
    public function evaluate(AssetLoan $loan, ?CarbonInterface $now = null): LoanTimingResult
    {
        if ($loan->actual_return_date !== null) {
            return new LoanTimingResult(LoanState::Returned, null, null);
        }

        $reference = CarbonImmutable::instance($now ?? FiscalCalendar::now());
        $today = CarbonImmutable::createFromFormat(
            'Y-m-d',
            $reference->setTimezone(FiscalCalendar::TIMEZONE)->format('Y-m-d'),
            'UTC',
        )->startOfDay();
        $planned = CarbonImmutable::createFromFormat('Y-m-d', $loan->planned_return_date->format('Y-m-d'), 'UTC')->startOfDay();

        $days = (int) $today->diffInDays($planned, false);

        if ($days < 0) {
            return new LoanTimingResult(LoanState::Overdue, -$days, null);
        }

        return new LoanTimingResult(LoanState::Running, null, $days);
    }
}
