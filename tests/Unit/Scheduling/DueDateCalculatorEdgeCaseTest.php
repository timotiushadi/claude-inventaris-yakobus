<?php

namespace Tests\Unit\Scheduling;

use App\Enums\IntervalBasis;
use App\Enums\IntervalType;
use App\Support\Scheduling\DueDateCalculator;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

/**
 * Checkpoint 6.2a -- celah karakterisasi `DueDateCalculatorTest`: cabang basis
 * tanggal bayar pada akhir bulan/tahun (tanpa jangkar) tidak punya kasus jepit
 * sejak 4.5a. Berkas lama sengaja tidak diubah (bukti Tipe A tidak berubah).
 *
 * Catatan mutan setara: `addMonthsNoOverflow`/`addYearsNoOverflow` di cabang
 * basis tenggat dan tanggal tetap berangkat dari tanggal 1 (`startOfMonth()`/
 * `startOfYear()`), jadi tidak pernah meluap dan mutannya tidak bisa merah.
 * Hanya cabang basis bayar yang berangkat dari tanggal bayar apa adanya.
 */
class DueDateCalculatorEdgeCaseTest extends TestCase
{
    public function test_a_paid_date_month_interval_clamps_to_the_end_of_the_month(): void
    {
        $next = (new DueDateCalculator)->next(
            IntervalType::Month,
            1,
            IntervalBasis::PaidDate,
            CarbonImmutable::parse('2026-01-10'),
            CarbonImmutable::parse('2026-01-31'),
        );

        $this->assertSame('2026-02-28', $next->toDateString());
    }

    public function test_a_paid_date_year_interval_clamps_a_leap_day(): void
    {
        $next = (new DueDateCalculator)->next(
            IntervalType::Year,
            1,
            IntervalBasis::PaidDate,
            CarbonImmutable::parse('2028-02-29'),
            CarbonImmutable::parse('2028-02-29'),
        );

        $this->assertSame('2029-02-28', $next->toDateString());
    }
}
