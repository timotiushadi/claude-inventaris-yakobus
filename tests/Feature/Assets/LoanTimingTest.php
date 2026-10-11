<?php

namespace Tests\Feature\Assets;

use App\Enums\LoanState;
use App\Exceptions\AssetLoanException;
use App\Models\Asset;
use App\Models\AssetLoan;
use App\Models\Tenant;
use App\Support\Assets\FiscalCalendar;
use App\Support\Assets\Loans\LoanTiming;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\MasterStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Checkpoint 5.4b (G-85, BR-135) -- keterlambatan dihitung dari tanggal kalender WIB,
 * bukan UTC, dan penilaian per baris ({@see LoanTiming}) harus sepakat dengan saringan
 * kueri (`AssetLoanBuilder::overdue()`).
 */
class LoanTimingTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterStatusSeeder::class);
        $this->tenant = Tenant::factory()->create(['code' => 'SY']);
        app(TenantContext::class)->set($this->tenant);
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function loan(string $plannedReturn, array $overrides = []): AssetLoan
    {
        $asset = Asset::factory()->create(['tenant_id' => $this->tenant->id]);

        return AssetLoan::factory()->create([
            'asset_id' => $asset->id,
            'loan_date' => '2026-10-01',
            'planned_return_date' => $plannedReturn,
            ...$overrides,
        ])->fresh();
    }

    public function test_due_today_is_not_overdue_at_23_59_wib_and_the_day_before_is(): void
    {
        // 23.59 WIB tanggal 11 Oktober
        $this->travelTo('2026-10-11 16:59:59');

        $dueToday = app(LoanTiming::class)->evaluate($this->loan('2026-10-11'));
        $dueYesterday = app(LoanTiming::class)->evaluate($this->loan('2026-10-10'));

        $this->assertSame(LoanState::Running, $dueToday->state);
        $this->assertSame(0, $dueToday->daysRemaining);
        $this->assertNull($dueToday->daysOverdue);

        $this->assertSame(LoanState::Overdue, $dueYesterday->state);
        $this->assertSame(1, $dueYesterday->daysOverdue);
        $this->assertNull($dueYesterday->daysRemaining);
    }

    public function test_the_day_flips_at_midnight_wib_not_midnight_utc(): void
    {
        // 00.00 WIB tanggal 12 Oktober (masih 11 Oktober menurut UTC)
        $this->travelTo('2026-10-11 17:00:00');

        $result = app(LoanTiming::class)->evaluate($this->loan('2026-10-11'));

        $this->assertSame(LoanState::Overdue, $result->state);
        $this->assertSame(1, $result->daysOverdue);
    }

    public function test_a_future_plan_reports_the_remaining_days(): void
    {
        $this->travelTo('2026-10-11 03:00:00');

        $result = app(LoanTiming::class)->evaluate($this->loan('2026-10-14'));

        $this->assertSame(LoanState::Running, $result->state);
        $this->assertSame(3, $result->daysRemaining);
    }

    public function test_a_returned_loan_is_never_overdue(): void
    {
        $this->travelTo('2026-10-20 03:00:00');

        $result = app(LoanTiming::class)->evaluate($this->loan('2026-10-05', ['actual_return_date' => '2026-10-10']));

        $this->assertSame(LoanState::Returned, $result->state);
        $this->assertNull($result->daysOverdue);
        $this->assertNull($result->daysRemaining);
    }

    public function test_an_explicit_reference_time_overrides_now(): void
    {
        $this->travelTo('2026-10-01 03:00:00');
        $loan = $this->loan('2026-10-11');

        $this->assertSame(LoanState::Running, app(LoanTiming::class)->evaluate($loan)->state);
        $this->assertSame(
            LoanState::Overdue,
            app(LoanTiming::class)->evaluate($loan, FiscalCalendar::parseDate('2026-10-12'))->state,
        );
    }

    public function test_row_evaluation_agrees_with_the_overdue_query_on_the_boundary_dates(): void
    {
        $loans = collect(['2026-10-09', '2026-10-10', '2026-10-11', '2026-10-12'])
            ->map(fn (string $date): AssetLoan => $this->loan($date));
        $this->loan('2026-10-01', ['actual_return_date' => '2026-10-05']);

        foreach (['2026-10-11 16:59:59', '2026-10-11 17:00:00', '2026-10-11 03:00:00', '2026-10-12 17:00:00'] as $moment) {
            $this->travelTo($moment);
            $today = FiscalCalendar::now()->format('Y-m-d');

            $byQuery = AssetLoan::query()->overdue($today)->pluck('id')->sort()->values()->all();
            $byRow = $loans
                ->filter(fn (AssetLoan $loan): bool => app(LoanTiming::class)->evaluate($loan)->state === LoanState::Overdue)
                ->pluck('id')->sort()->values()->all();

            $this->assertSame($byRow, $byQuery, "Kesepakatan gagal pada {$moment}");
        }
    }

    public function test_open_excludes_returned_loans_and_both_scopes_are_read_only(): void
    {
        $open = $this->loan('2026-10-01');
        $this->loan('2026-10-01', ['actual_return_date' => '2026-10-05']);

        $this->assertSame([$open->id], AssetLoan::query()->open()->pluck('id')->all());
        $this->assertSame([$open->id], AssetLoan::query()->overdue('2026-10-11')->pluck('id')->all());

        $this->expectException(AssetLoanException::class);
        AssetLoan::query()->overdue('2026-10-11')->update(['note' => 'x']);
    }
}
