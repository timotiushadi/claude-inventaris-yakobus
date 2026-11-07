<?php

namespace Tests\Unit\WorkSessions;

use App\Enums\WorkSessionCloseReason;
use App\Enums\WorkSessionState;
use App\Models\WorkSession;
use App\Support\WorkSessions\WorkSessionTiming;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/**
 * Checkpoint 6.7a, W5 -- {@see WorkSessionTiming::evaluate()} (ADR-0013 butir 5, DA-13-3): batas 60 hari dari tanggal WIB
 * jangkar, mulai 00:00 WIB; peringatan H-7; jangkar `first_work_at` mengalahkan `created_at`; tertutup selalu `closed`.
 * Test unit murni, tanpa database. Anchor: sesi dibuat 2026-09-01 10:00 WIB (03:00 UTC); batas = 2026-10-31 00:00 WIB.
 */
class WorkSessionTimingTest extends TestCase
{
    private const OPENED_UTC = '2026-09-01 03:00:00';

    private function makeSession(string $createdUtc = self::OPENED_UTC, ?string $firstWorkUtc = null, ?string $closedUtc = null): WorkSession
    {
        $session = new WorkSession;
        $session->forceFill([
            'created_at' => CarbonImmutable::parse($createdUtc, 'UTC'),
            'first_work_at' => $firstWorkUtc === null ? null : CarbonImmutable::parse($firstWorkUtc, 'UTC'),
            'closed_at' => $closedUtc === null ? null : CarbonImmutable::parse($closedUtc, 'UTC'),
            'closed_reason' => $closedUtc === null ? null : WorkSessionCloseReason::Petugas,
        ]);

        return $session;
    }

    private function at(string $wibDateTime): CarbonImmutable
    {
        return CarbonImmutable::parse($wibDateTime, 'Asia/Jakarta');
    }

    public function test_w5_day_by_day_around_the_deadline(): void
    {
        $session = $this->makeSession();
        // D = 2026-09-01 (WIB). D+52 = 2026-10-23, D+53 = 10-24, D+59 = 10-30, D+60 = 10-31, D+61 = 11-01.
        $cases = [
            '2026-10-23 12:00:00' => [WorkSessionState::Open, 8],
            '2026-10-24 12:00:00' => [WorkSessionState::Expiring, 7],
            '2026-10-30 12:00:00' => [WorkSessionState::Expiring, 1],
            '2026-10-31 12:00:00' => [WorkSessionState::Expired, 0],
            '2026-11-01 12:00:00' => [WorkSessionState::Expired, 0],
        ];

        foreach ($cases as $now => [$state, $remaining]) {
            $result = WorkSessionTiming::evaluate($session, $this->at($now));
            $this->assertSame($state, $result->state, "state pada {$now}");
            $this->assertSame($remaining, $result->daysRemaining, "sisa pada {$now}");
            $this->assertSame('2026-10-31', $result->deadlineDate);
            $this->assertSame('opened', $result->anchor);
        }
    }

    public function test_w5_the_boundary_is_midnight_wib_not_utc(): void
    {
        $session = $this->makeSession();

        $this->assertSame(WorkSessionState::Expiring, WorkSessionTiming::evaluate($session, $this->at('2026-10-30 23:59:59'))->state, '23:59:59 WIB hari ke-59 masih terbuka');
        $this->assertSame(WorkSessionState::Expired, WorkSessionTiming::evaluate($session, $this->at('2026-10-31 00:00:00'))->state, '00:00:00 WIB hari ke-60 sudah habis');
        // Padanan UTC: 2026-10-30 16:59:59 UTC = 23:59:59 WIB; 17:00:00 UTC = 00:00:00 WIB.
        $this->assertSame(WorkSessionState::Expiring, WorkSessionTiming::evaluate($session, CarbonImmutable::parse('2026-10-30 16:59:59', 'UTC'))->state);
        $this->assertSame(WorkSessionState::Expired, WorkSessionTiming::evaluate($session, CarbonImmutable::parse('2026-10-30 17:00:00', 'UTC'))->state);
    }

    public function test_w5_the_anchor_date_is_the_wib_date_not_the_utc_date(): void
    {
        // 2026-09-01 16:59:59 UTC = 23:59:59 WIB tanggal 09-01 -> batas 10-31; 17:00:00 UTC = 09-02 WIB -> batas 11-01.
        $before = $this->makeSession('2026-09-01 16:59:59');
        $after = $this->makeSession('2026-09-01 17:00:00');
        $now = $this->at('2026-10-15 12:00:00');

        $this->assertSame('2026-10-31', WorkSessionTiming::evaluate($before, $now)->deadlineDate);
        $this->assertSame('2026-11-01', WorkSessionTiming::evaluate($after, $now)->deadlineDate);
    }

    public function test_w5_first_work_at_beats_created_at_as_the_anchor(): void
    {
        $session = $this->makeSession(self::OPENED_UTC, '2026-10-10 03:00:00');
        $result = WorkSessionTiming::evaluate($session, $this->at('2026-11-15 12:00:00'));

        // Dengan jangkar dibuka sesi sudah habis (batas 10-31); dengan jangkar pengerjaan batas 12-09.
        $this->assertSame('first_work', $result->anchor);
        $this->assertSame('2026-12-09', $result->deadlineDate);
        $this->assertSame(WorkSessionState::Open, $result->state);
        $this->assertSame(24, $result->daysRemaining);
        $this->assertSame(36, $result->ageDays);
    }

    public function test_w5_a_closed_session_is_always_closed_whatever_the_time(): void
    {
        $session = $this->makeSession(self::OPENED_UTC, null, '2026-09-02 03:00:00');

        foreach (['2026-09-02 12:00:00', '2026-12-31 12:00:00'] as $now) {
            $result = WorkSessionTiming::evaluate($session, $this->at($now));
            $this->assertSame(WorkSessionState::Closed, $result->state);
            $this->assertNull($result->daysRemaining);
        }
    }

    public function test_w5_the_deadline_instant_follows_the_same_anchor_as_evaluate(): void
    {
        $session = $this->makeSession(self::OPENED_UTC, '2026-10-10 03:00:00');
        $result = WorkSessionTiming::evaluate($session, $this->at('2026-11-15 12:00:00'));

        // Jangkar first_work_at (10 Okt WIB) -> batas 9 Des 00:00 WIB = 8 Des 17:00 UTC; deadlineDate setuju dengan instan.
        $this->assertSame('2026-12-09', $result->deadlineDate);
        $this->assertSame('2026-12-08 17:00:00', WorkSessionTiming::deadlineInstant($session)->format('Y-m-d H:i:s'));
    }

    public function test_w5_the_deadline_instant_is_midnight_wib_expressed_in_utc(): void
    {
        $this->assertSame('2026-10-30 17:00:00', WorkSessionTiming::deadlineInstant($this->makeSession())->format('Y-m-d H:i:s'));
        $this->assertSame('UTC', WorkSessionTiming::deadlineInstant($this->makeSession())->getTimezone()->getName());
    }
}
