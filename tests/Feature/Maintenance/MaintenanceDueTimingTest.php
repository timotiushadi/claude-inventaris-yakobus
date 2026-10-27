<?php

namespace Tests\Feature\Maintenance;

use App\Enums\MaintenanceDueState;
use App\Models\AssetMaintenanceSchedule;
use App\Support\Assets\FiscalCalendar;
use App\Support\Maintenance\MaintenanceDueTiming;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Checkpoint 6.4a (T1 sampai T3; G-204, K-1 sampai K-3) -- penilai tunggal keadaan jatuh tempo
 * {@see MaintenanceDueTiming}: fungsi murni (tanpa database), tanggal kalender WIB, tenggat hari ini
 * BELUM terlambat. Waktu dibekukan lewat `travelTo` (Laravel menyetel Carbon dan CarbonImmutable).
 */
class MaintenanceDueTimingTest extends TestCase
{
    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    private function schedule(?string $nextDue, bool $active = true): AssetMaintenanceSchedule
    {
        return new AssetMaintenanceSchedule(['is_active' => $active, 'next_due_at' => $nextDue]);
    }

    /**
     * @return array{0: string, 1: int|null, 2: int|null}
     */
    private function evaluate(string $now, ?string $nextDue, bool $active = true, bool $excluded = false): array
    {
        $this->assertSame('UTC', config('app.timezone'), 'Prasyarat: aplikasi berjalan di UTC, hari WIB berbeda dengan hari UTC.');
        $this->travelTo(CarbonImmutable::parse($now, 'UTC'));

        $result = app(MaintenanceDueTiming::class)->evaluate($this->schedule($nextDue, $active), $excluded);

        return [$result->state->value, $result->daysOverdue, $result->daysRemaining];
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: int|null, 3: int|null}>
     */
    public static function aroundToday(): array
    {
        // Sekarang 15 Oktober 2026 10.00 WIB. [tenggat, state, hari terlambat, hari tersisa]
        return [
            '30 Sep: terlambat 15 hari' => ['2026-09-30', 'overdue', 15, null],
            '14 Okt: terlambat 1 hari' => ['2026-10-14', 'overdue', 1, null],
            '15 Okt: jatuh tempo hari ini' => ['2026-10-15', 'due', null, 0],
            '16 Okt: mendekati, 1 hari' => ['2026-10-16', 'upcoming', null, 1],
            '31 Okt: hari terakhir bulan, mendekati' => ['2026-10-31', 'upcoming', null, 16],
            '1 Nov: bulan berikutnya' => ['2026-11-01', 'later', null, 17],
        ];
    }

    // T1
    #[DataProvider('aroundToday')]
    public function test_t1_the_state_and_the_day_counts_around_today(string $nextDue, string $state, ?int $overdue, ?int $remaining): void
    {
        $this->assertSame([$state, $overdue, $remaining], $this->evaluate('2026-10-15 03:00:00', $nextDue));
    }

    // T2
    public function test_t2_the_day_flips_at_midnight_wib_not_midnight_utc(): void
    {
        // 31 Okt 23.59.59 WIB: 31 Okt masih hari ini.
        $this->assertSame(['due', null, 0], $this->evaluate('2026-10-31 16:59:59', '2026-10-31'));
        $this->assertSame(['later', null, 30], $this->evaluate('2026-10-31 16:59:59', '2026-11-30'));

        // 1 Nov 00.00 WIB (masih 31 Okt menurut UTC): 31 Okt sudah terlewat.
        $this->assertSame(['overdue', 1, null], $this->evaluate('2026-10-31 17:00:00', '2026-10-31'));
        $this->assertSame(['due', null, 0], $this->evaluate('2026-10-31 17:00:00', '2026-11-01'));
        $this->assertSame(['upcoming', null, 29], $this->evaluate('2026-10-31 17:00:00', '2026-11-30'));
    }

    // T3
    public function test_t3_the_year_end_and_the_leap_day(): void
    {
        // 31 Des 2026 17.00 UTC = 1 Jan 2027 00.00 WIB.
        $this->assertSame(['overdue', 1, null], $this->evaluate('2026-12-31 17:00:00', '2026-12-31'));
        $this->assertSame(['upcoming', null, 30], $this->evaluate('2026-12-31 17:00:00', '2027-01-31'));

        // 29 Feb 2028 12.00 WIB (kabisat): hari terakhir bulan; 1 Mar sudah bulan berikutnya.
        $this->assertSame(['due', null, 0], $this->evaluate('2028-02-29 05:00:00', '2028-02-29'));
        $this->assertSame(['later', null, 1], $this->evaluate('2028-02-29 05:00:00', '2028-03-01'));
    }

    public function test_the_month_boundary_formula_handles_december_and_leap_years(): void
    {
        $this->assertSame('2027-01-01', MaintenanceDueTiming::nextMonthStart('2026-12-31'));
        $this->assertSame('2028-03-01', MaintenanceDueTiming::nextMonthStart('2028-02-29'));
        $this->assertSame('2026-11-01', MaintenanceDueTiming::nextMonthStart('2026-10-01'));
    }

    public function test_an_explicit_reference_time_overrides_now_and_today_wib_follows_wib(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-01 03:00:00', 'UTC'));
        $timing = app(MaintenanceDueTiming::class);
        $schedule = $this->schedule('2026-10-11');

        $this->assertSame(MaintenanceDueState::Upcoming, $timing->evaluate($schedule, false)->state);
        $this->assertSame(
            MaintenanceDueState::Overdue,
            $timing->evaluate($schedule, false, FiscalCalendar::parseDate('2026-10-12'))->state,
        );
        $this->assertSame('2026-11-01', MaintenanceDueTiming::todayWib(CarbonImmutable::parse('2026-10-31 17:00:00', 'UTC')));
    }

    public function test_no_schedule_inactive_empty_due_date_or_excluded_asset_is_none(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-10-15 03:00:00', 'UTC'));
        $timing = app(MaintenanceDueTiming::class);

        $this->assertSame(MaintenanceDueState::None, $timing->evaluate(null, false)->state);
        $this->assertSame(['none', null, null], $this->evaluate('2026-10-15 03:00:00', '2026-10-01', active: false));
        $this->assertSame(['none', null, null], $this->evaluate('2026-10-15 03:00:00', null));
        $this->assertSame(['none', null, null], $this->evaluate('2026-10-15 03:00:00', '2026-10-01', excluded: true));
    }
}
