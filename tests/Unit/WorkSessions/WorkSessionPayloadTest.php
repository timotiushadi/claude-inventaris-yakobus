<?php

namespace Tests\Unit\WorkSessions;

use App\Enums\WorkSessionCloseReason;
use App\Models\WorkSession;
use App\Support\WorkSessions\WorkSessionPayload;
use App\Support\WorkSessions\WorkSessionTiming;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/**
 * Checkpoint 6.7a, W26 -- {@see WorkSessionPayload}: kunci PERSIS daftar putih (tanpa `token_hash`, `tenant_id`,
 * `purchase_order_id`, slot, dan id pengguna) dan keadaan batas waktu dari {@see WorkSessionTiming} dengan `$now` yang
 * dibekukan pemanggil. Test unit murni, tanpa database.
 */
class WorkSessionPayloadTest extends TestCase
{
    private function makeSession(?string $closedUtc = null): WorkSession
    {
        $session = new WorkSession;
        $session->forceFill([
            'id' => '0198aaaa-0000-7000-8000-000000000001',
            'tenant_id' => '0198aaaa-0000-7000-8000-0000000000aa',
            'purchase_order_id' => '0198aaaa-0000-7000-8000-0000000000bb',
            'spk_number' => 'SPK/9',
            'session_date' => CarbonImmutable::parse('2026-09-10', 'UTC'),
            'token_hash' => hash('sha256', 'rahasia'),
            'token_issued_by' => '0198aaaa-0000-7000-8000-0000000000cc',
            'opened_by' => '0198aaaa-0000-7000-8000-0000000000cc',
            'open_purchase_order_id' => $closedUtc === null ? '0198aaaa-0000-7000-8000-0000000000bb' : null,
            'created_at' => CarbonImmutable::parse('2026-09-01 03:00:00', 'UTC'),
            'first_work_at' => null,
            'closed_at' => $closedUtc === null ? null : CarbonImmutable::parse($closedUtc, 'UTC'),
            'closed_reason' => $closedUtc === null ? null : WorkSessionCloseReason::Petugas,
            'closed_by' => $closedUtc === null ? null : '0198aaaa-0000-7000-8000-0000000000cc',
        ]);

        return $session;
    }

    public function test_w26_the_payload_has_exactly_the_whitelisted_keys_and_leaks_no_internal_column(): void
    {
        $payload = WorkSessionPayload::for($this->makeSession(), CarbonImmutable::parse('2026-10-15 03:00:00', 'UTC'));

        $this->assertSame(
            ['id', 'spk_number', 'session_date', 'state', 'deadline_date', 'days_remaining', 'opened_at', 'first_work_at', 'closed_at', 'closed_reason'],
            array_keys($payload),
        );

        $dump = json_encode($payload);

        foreach (['token_hash', 'tenant_id', 'purchase_order_id', 'open_purchase_order_id', hash('sha256', 'rahasia'), '0198aaaa-0000-7000-8000-0000000000aa', '0198aaaa-0000-7000-8000-0000000000bb', '0198aaaa-0000-7000-8000-0000000000cc'] as $secret) {
            $this->assertStringNotContainsString($secret, (string) $dump);
        }

        $this->assertSame('SPK/9', $payload['spk_number']);
        $this->assertSame('2026-09-10', $payload['session_date']);
        $this->assertSame('2026-09-01T03:00:00+00:00', $payload['opened_at']);
        $this->assertNull($payload['closed_at']);
        $this->assertNull($payload['closed_reason']);
    }

    public function test_w26_state_deadline_and_days_come_from_the_timing_with_the_frozen_now(): void
    {
        $session = $this->makeSession();

        foreach (['2026-10-15 03:00:00', '2026-10-27 03:00:00', '2026-10-31 03:00:00'] as $nowUtc) {
            $now = CarbonImmutable::parse($nowUtc, 'UTC');
            $timing = WorkSessionTiming::evaluate($session, $now);
            $payload = WorkSessionPayload::for($session, $now);

            $this->assertSame($timing->state->value, $payload['state']);
            $this->assertSame($timing->deadlineDate, $payload['deadline_date']);
            $this->assertSame($timing->daysRemaining, $payload['days_remaining']);
        }

        // Kontrol positif: tiga "sekarang" itu memang menghasilkan tiga keadaan yang berbeda (open, expiring, expired).
        $states = array_map(fn (string $nowUtc): string => WorkSessionPayload::for($session, CarbonImmutable::parse($nowUtc, 'UTC'))['state'], ['2026-10-15 03:00:00', '2026-10-27 03:00:00', '2026-10-31 03:00:00']);
        $this->assertSame(['open', 'expiring', 'expired'], $states);
    }

    public function test_w26_a_closed_session_reports_closed_with_its_reason_and_time(): void
    {
        $payload = WorkSessionPayload::for($this->makeSession('2026-09-05 03:00:00'), CarbonImmutable::parse('2026-12-31 03:00:00', 'UTC'));

        $this->assertSame('closed', $payload['state']);
        $this->assertNull($payload['days_remaining']);
        $this->assertSame('petugas', $payload['closed_reason']);
        $this->assertSame('2026-09-05T03:00:00+00:00', $payload['closed_at']);
    }
}
