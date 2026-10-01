<?php

namespace Tests\Unit\ChildItems;

use App\Enums\DueState;
use App\Support\Assets\ChildItems\DueStatus;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Checkpoint 4.5a -- penilaian tenggat Tipe A. Test unit murni; "sekarang"
 * selalu diberikan lewat argumen, tidak bergantung pada jam mesin.
 */
class DueStatusTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: DueState, 2: int}>
     */
    public static function boundaries(): array
    {
        // hari ini (WIB) = 2026-10-01; tenggat dan hasil
        return [
            'lewat 1 hari' => ['2026-09-30', DueState::Overdue, -1],
            'lewat 10 hari' => ['2026-09-21', DueState::Overdue, -10],
            'jatuh tempo hari ini' => ['2026-10-01', DueState::Approaching, 0],
            'besok' => ['2026-10-02', DueState::Approaching, 1],
            'tepat 30 hari' => ['2026-10-31', DueState::Approaching, 30],
            '31 hari' => ['2026-11-01', DueState::Normal, 31],
            'setahun lagi' => ['2027-10-01', DueState::Normal, 365],
        ];
    }

    #[DataProvider('boundaries')]
    public function test_state_and_signed_days(string $due, DueState $state, int $days): void
    {
        $now = CarbonImmutable::parse('2026-10-01 10:00:00', 'Asia/Jakarta');

        $result = (new DueStatus)->evaluate(CarbonImmutable::parse($due), $now);

        $this->assertSame($state, $result->state);
        $this->assertSame($days, $result->days);
    }

    public function test_no_active_due_date_means_none(): void
    {
        $result = (new DueStatus)->evaluate(null, CarbonImmutable::parse('2026-10-01'));

        $this->assertSame(DueState::None, $result->state);
        $this->assertNull($result->days);
    }

    public function test_today_is_counted_in_jakarta_time_not_utc(): void
    {
        // 18:00 UTC tanggal 1 Oktober = 01:00 WIB tanggal 2 Oktober.
        $now = CarbonImmutable::parse('2026-10-01 18:00:00', 'UTC');
        $status = new DueStatus;

        $onSecond = $status->evaluate(CarbonImmutable::parse('2026-10-02'), $now);
        $onFirst = $status->evaluate(CarbonImmutable::parse('2026-10-01'), $now);

        $this->assertSame(0, $onSecond->days);
        $this->assertSame(DueState::Approaching, $onSecond->state);
        $this->assertSame(-1, $onFirst->days);
        $this->assertSame(DueState::Overdue, $onFirst->state);
    }

    public function test_just_before_midnight_utc_is_still_the_same_day_in_jakarta_morning(): void
    {
        // 16:59 UTC tanggal 1 Oktober = 23:59 WIB tanggal 1 Oktober.
        $now = CarbonImmutable::parse('2026-10-01 16:59:00', 'UTC');

        $result = (new DueStatus)->evaluate(CarbonImmutable::parse('2026-10-01'), $now);

        $this->assertSame(0, $result->days);
    }

    public function test_the_time_of_day_of_the_due_date_is_ignored(): void
    {
        $now = CarbonImmutable::parse('2026-10-01 10:00:00', 'Asia/Jakarta');

        $result = (new DueStatus)->evaluate(CarbonImmutable::parse('2026-10-01 23:59:59'), $now);

        $this->assertSame(0, $result->days);
    }

    public function test_active_due_date_is_the_current_due_date_until_paid_then_the_next_one(): void
    {
        $due = CarbonImmutable::parse('2026-03-17');
        $paid = CarbonImmutable::parse('2026-03-25');
        $next = CarbonImmutable::parse('2027-03-17');
        $status = new DueStatus;

        $this->assertSame($due, $status->activeDueDate($due, null, null));
        $this->assertSame($next, $status->activeDueDate($due, $paid, $next));
        $this->assertNull($status->activeDueDate($due, $paid, null), '"Sekali saja" yang sudah tuntas tidak punya tenggat aktif.');
        $this->assertNull($status->activeDueDate(null, null, null));
    }
}
