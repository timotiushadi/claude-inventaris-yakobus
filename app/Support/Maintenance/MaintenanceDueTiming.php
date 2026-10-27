<?php

namespace App\Support\Maintenance;

use App\Enums\MaintenanceDueState;
use App\Models\AssetMaintenanceSchedule;
use App\Models\Builders\AssetMaintenanceScheduleBuilder;
use App\Models\MasterStatus;
use App\Support\Assets\FiscalCalendar;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * SATU-SATUNYA penilai keadaan jatuh tempo Jadwal Pemeliharaan per baris (checkpoint 6.4a, G-204,
 * K-1 sampai K-3). Fungsi murni, tanpa database. Kembarannya di sisi kueri adalah scope
 * {@see AssetMaintenanceScheduleBuilder::recommendable()}, `dueInMonth()`, dan `overdue()`;
 * kesepakatan keduanya diuji. Jangan menulis rumus ketiga (di payload, controller, atau klien).
 *
 * Aturan (semua menurut kalender WIB, hanya tanggal): terlambat = tenggat SEBELUM hari ini; tenggat
 * hari ini adalah `Due` dan BELUM terlambat (pola G-148); `Upcoming` = sesudah hari ini sampai hari
 * terakhir bulan berjalan; `Later` = bulan berikutnya atau sesudahnya. Jadwal nonaktif, tenggat
 * kosong, tanpa jadwal, atau aset berstatus milik proses ({@see MasterStatus::isOwnedByProcess()})
 * adalah `None`. Status kustom Admin yang mengunci transaksi TIDAK dikecualikan (pencatat menerimanya).
 *
 * Yang dibandingkan hanya tanggal kalender, dibuat ulang dari string `Y-m-d` sebagai tengah malam
 * UTC di KEDUA sisi. Jangan membandingkan cast `immutable_date` dengan `FiscalCalendar::today()`:
 * selisih tujuh jam menggeser hari. Pola sama dengan `LoanTiming`.
 */
final class MaintenanceDueTiming
{
    public function evaluate(?AssetMaintenanceSchedule $schedule, bool $assetExcluded, ?CarbonInterface $now = null): MaintenanceDueResult
    {
        if ($assetExcluded || $schedule === null || ! $schedule->is_active || $schedule->next_due_at === null) {
            return new MaintenanceDueResult(MaintenanceDueState::None, null, null);
        }

        $today = self::todayUtcMidnight($now);
        $due = CarbonImmutable::createFromFormat('Y-m-d', $schedule->next_due_at->format('Y-m-d'), 'UTC')->startOfDay();
        $days = (int) $today->diffInDays($due, false);

        if ($days < 0) {
            return new MaintenanceDueResult(MaintenanceDueState::Overdue, -$days, null);
        }

        if ($days === 0) {
            return new MaintenanceDueResult(MaintenanceDueState::Due, null, 0);
        }

        $state = $due->format('Y-m-d') < self::nextMonthStart($today->format('Y-m-d'))
            ? MaintenanceDueState::Upcoming
            : MaintenanceDueState::Later;

        return new MaintenanceDueResult($state, null, $days);
    }

    /**
     * Hari ini menurut kalender WIB ('Y-m-d'), satu-satunya sumber "hari ini" penilai dan scope.
     */
    public static function todayWib(?CarbonInterface $now = null): string
    {
        return self::todayUtcMidnight($now)->format('Y-m-d');
    }

    /**
     * Hari pertama bulan berikutnya ('Y-m-d') dari tanggal `$todayWib`; batas atas (eksklusif) bulan berjalan.
     * Satu-satunya rumus batas bulan: dipakai penilai dan scope `dueInMonth()`.
     */
    public static function nextMonthStart(string $todayWib): string
    {
        return CarbonImmutable::createFromFormat('Y-m-d', $todayWib, 'UTC')
            ->startOfMonth()->addMonthNoOverflow()->format('Y-m-d');
    }

    private static function todayUtcMidnight(?CarbonInterface $now): CarbonImmutable
    {
        $reference = CarbonImmutable::instance($now ?? FiscalCalendar::now());

        return CarbonImmutable::createFromFormat(
            'Y-m-d',
            $reference->setTimezone(FiscalCalendar::TIMEZONE)->format('Y-m-d'),
            'UTC',
        )->startOfDay();
    }
}
