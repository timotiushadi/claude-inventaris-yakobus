<?php

namespace Tests\Concerns;

use App\Enums\WorkSessionCloseReason;
use App\Enums\WorkSessionState;
use App\Models\PurchaseOrder;
use App\Models\Tenant;
use App\Models\WorkSession;
use App\Support\WorkSessions\WorkSessionTiming;
use Carbon\CarbonImmutable;

/**
 * Grid W6/M113 (checkpoint 6.7a): dua belas jangkar sesi (dibuat WIB, `first_work_at`, tertutup) dikalikan enam "sekarang"
 * (titik tepat batas dan satu detik sebelum/sesudahnya), lalu himpunan id dari `WorkSession::open($now)` / `expired($now)`
 * dibandingkan SAMA PERSIS dengan penilai per baris {@see WorkSessionTiming::evaluate()}. Satu-satunya tempat grid ini
 * dibangun: SQLite (W6) dan MySQL dengan beberapa zona waktu sesi (M113) memakainya.
 */
trait AssertsWorkSessionTimingGrid
{
    /**
     * @return list<array{created: string, first_work: ?string, closed: bool}> waktu WIB
     */
    private function timingAnchors(): array
    {
        return [
            ['created' => '2026-09-01 00:00:00', 'first_work' => null, 'closed' => false],
            ['created' => '2026-09-01 00:00:01', 'first_work' => null, 'closed' => false],
            ['created' => '2026-08-31 23:59:59', 'first_work' => null, 'closed' => false],
            ['created' => '2026-09-01 23:59:59', 'first_work' => null, 'closed' => false],
            ['created' => '2026-09-02 00:00:00', 'first_work' => null, 'closed' => false],
            ['created' => '2026-07-01 09:00:00', 'first_work' => '2026-09-01 00:00:00', 'closed' => false],
            ['created' => '2026-07-01 09:00:00', 'first_work' => '2026-08-31 23:59:59', 'closed' => false],
            ['created' => '2026-09-05 09:00:00', 'first_work' => '2026-09-02 00:00:00', 'closed' => false],
            ['created' => '2026-10-01 09:00:00', 'first_work' => null, 'closed' => false],
            ['created' => '2026-06-01 09:00:00', 'first_work' => null, 'closed' => false],
            ['created' => '2026-09-01 00:00:00', 'first_work' => null, 'closed' => true],
            ['created' => '2026-06-01 09:00:00', 'first_work' => null, 'closed' => true],
        ];
    }

    /**
     * @return list<CarbonImmutable>
     */
    private function timingNows(): array
    {
        return array_map(fn (string $wib): CarbonImmutable => CarbonImmutable::parse($wib, 'Asia/Jakarta'), [
            '2026-10-30 23:59:59',
            '2026-10-31 00:00:00',
            '2026-10-31 00:00:01',
            '2026-11-01 00:00:00',
            '2026-10-24 12:00:00',
            '2026-12-15 12:00:00',
        ]);
    }

    /**
     * Bangun dua belas sesi di tenant ini (masing-masing PO sendiri supaya slot UNIQUE tidak bentrok).
     *
     * @return list<WorkSession>
     */
    private function buildTimingGrid(Tenant $tenant): array
    {
        $sessions = [];

        foreach ($this->timingAnchors() as $anchor) {
            $created = CarbonImmutable::parse($anchor['created'], 'Asia/Jakarta')->utc();
            $factory = WorkSession::factory()->state([
                'purchase_order_id' => PurchaseOrder::factory()->create(['tenant_id' => $tenant->id])->id,
                'created_at' => $created,
                'updated_at' => $created,
            ]);

            if ($anchor['closed']) {
                $factory = $factory->closed(WorkSessionCloseReason::Petugas, $created->addHour());
            }

            $session = $factory->create();

            if ($anchor['first_work'] !== null) {
                WorkSession::unlocking(['first_work_at'], fn () => $session->forceFill(['first_work_at' => CarbonImmutable::parse($anchor['first_work'], 'Asia/Jakarta')->utc()])->save());
            }

            $sessions[] = $session->fresh();
        }

        return $sessions;
    }

    /**
     * Himpunan id dari builder harus SAMA PERSIS dengan penilai per baris untuk setiap "sekarang".
     *
     * @param  list<WorkSession>  $sessions
     */
    private function assertBuilderAgreesWithTheEvaluator(array $sessions): void
    {
        foreach ($this->timingNows() as $now) {
            $expectedOpen = [];
            $expectedExpired = [];

            foreach ($sessions as $session) {
                $state = WorkSessionTiming::evaluate($session, $now)->state;

                if (in_array($state, [WorkSessionState::Open, WorkSessionState::Expiring], true)) {
                    $expectedOpen[] = $session->id;
                } elseif ($state === WorkSessionState::Expired) {
                    $expectedExpired[] = $session->id;
                }
            }

            sort($expectedOpen);
            sort($expectedExpired);
            $actualOpen = WorkSession::query()->open($now)->pluck('id')->all();
            $actualExpired = WorkSession::query()->expired($now)->pluck('id')->all();
            sort($actualOpen);
            sort($actualExpired);

            $label = $now->setTimezone('Asia/Jakarta')->format('Y-m-d H:i:s').' WIB';
            $this->assertSame($expectedOpen, $actualOpen, "open() pada {$label}");
            $this->assertSame($expectedExpired, $actualExpired, "expired() pada {$label}");
            $this->assertSame([], array_values(array_intersect($actualOpen, $actualExpired)), "open dan expired saling lepas pada {$label}");
        }
    }
}
