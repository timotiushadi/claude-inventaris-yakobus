<?php

namespace Tests\Feature\WorkSessions;

use App\Models\WorkSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AssertsWorkSessionTimingGrid;
use Tests\Concerns\BuildsWorkSessions;
use Tests\TestCase;

/**
 * Checkpoint 6.7a, W6 -- `WorkSessionBuilder::open()` / `expired()` sepakat PERSIS dengan `WorkSessionTiming::evaluate()` pada
 * grid dua belas jangkar x enam "sekarang" (termasuk titik tepat batas dan satu detik di sekitarnya). Sesi tertutup tidak
 * muncul di keduanya. Bukti batas tanggal di MySQL sungguhan: M113.
 */
class WorkSessionBuilderTest extends TestCase
{
    use AssertsWorkSessionTimingGrid, BuildsWorkSessions, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpPurchaseOrders();
    }

    protected function tearDown(): void
    {
        $this->tearDownPurchaseOrders();

        parent::tearDown();
    }

    public function test_w6_the_builder_and_the_evaluator_return_the_same_sets_on_the_whole_grid(): void
    {
        $sessions = $this->buildTimingGrid($this->tenant);
        $this->assertCount(12, $sessions);

        $this->assertBuilderAgreesWithTheEvaluator($sessions);

        // Kontrol positif: grid memang memuat sesi di kedua sisi batas pada "sekarang" tepat di batas.
        $boundary = $this->timingNows()[1];
        $this->assertNotEmpty(WorkSession::query()->open($boundary)->pluck('id')->all());
        $this->assertNotEmpty(WorkSession::query()->expired($boundary)->pluck('id')->all());
    }

    public function test_w6_the_scopes_follow_a_table_alias(): void
    {
        // Tenant scope global memakai nama tabel model (bukan alias), jadi dilepas khusus di sini; yang diuji hanya scope jangkar.
        $sessions = $this->buildTimingGrid($this->tenant);
        $boundary = $this->timingNows()[1];

        $plainOpen = WorkSession::query()->open($boundary)->pluck('id')->sort()->values()->all();
        $aliasedOpen = WorkSession::query()->withoutGlobalScopes()->from('work_sessions as s')->open($boundary)->pluck('s.id')->sort()->values()->all();
        $aliasedExpired = WorkSession::query()->withoutGlobalScopes()->from('work_sessions as s')->expired($boundary)->pluck('s.id')->sort()->values()->all();

        $this->assertNotEmpty($plainOpen);
        $this->assertSame($plainOpen, $aliasedOpen);
        $this->assertSame(WorkSession::query()->expired($boundary)->pluck('id')->sort()->values()->all(), $aliasedExpired);
        $this->assertCount(12, $sessions);
    }

    public function test_w6_closed_sessions_never_appear_in_either_set(): void
    {
        $sessions = $this->buildTimingGrid($this->tenant);
        $closed = collect($sessions)->filter(fn (WorkSession $session): bool => $session->closed_at !== null)->pluck('id')->all();
        $this->assertCount(2, $closed);

        foreach ($this->timingNows() as $now) {
            $this->assertSame([], array_values(array_intersect($closed, WorkSession::query()->open($now)->pluck('id')->all())));
            $this->assertSame([], array_values(array_intersect($closed, WorkSession::query()->expired($now)->pluck('id')->all())));
        }
    }
}
