<?php

namespace Tests\Feature\Maintenance;

use App\Enums\IntervalBasis;
use App\Enums\IntervalType;
use App\Models\Asset;
use App\Models\AssetMaintenance;
use App\Models\AssetMaintenanceSchedule;
use App\Models\User;
use App\Models\WorkType;
use App\Support\Assets\FiscalCalendar;
use App\Support\Maintenance\MaintenanceRecorder;
use App\Support\Scheduling\DueDateCalculator;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\PreparesChildItemTests;
use Tests\TestCase;

/**
 * Checkpoint 6.3a -- kotak "Perbarui jadwal" (R8-R15): pencatat memajukan jadwal lewat
 * `MaintenanceScheduleEditor::applyMaintenance()` dengan rumus satu-satunya `DueDateCalculator`
 * (basis tanggal bayar dan tenggat, pengejaran K4, sekali saja K3 B', konflik, tanggal lebih tua).
 */
class MaintenanceRecordScheduleTest extends TestCase
{
    use PreparesChildItemTests, RefreshDatabase;

    private WorkType $workType;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedChildItemWorld();
        app(TenantContext::class)->set($this->tenant);
        // 26 Oktober 2026, 10:00 WIB.
        $this->travelTo(Carbon::parse('2026-10-26 10:00:00', 'Asia/Jakarta'));
        Storage::fake('local');
        $this->workType = WorkType::factory()->create(['tenant_id' => $this->tenant->id]);
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function schedule(Asset $asset, array $attributes = []): AssetMaintenanceSchedule
    {
        $type = $attributes['interval_type'] ?? IntervalType::Month;
        $next = $attributes['next_due_at'] ?? '2026-11-10';
        $anchor = app(DueDateCalculator::class)->deriveAnchor($type, FiscalCalendar::parseDate($next));

        return AssetMaintenanceSchedule::factory()->create([
            'asset_id' => $asset->id,
            'anchor_day' => $anchor['day'],
            'anchor_month' => $anchor['month'],
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function record(Asset $asset, string $date, ?string $expected, bool $update = true, array $overrides = []): TestResponse
    {
        return $this->actingAsRole('admin')->post(route('assets.maintenances.store', $asset), [
            'maintenance_date' => $date,
            'master_work_type_id' => $this->workType->id,
            'update_schedule' => $update,
            'expected_next_due_at' => $expected,
            ...$overrides,
        ]);
    }

    private function rowCount(): int
    {
        return AssetMaintenance::query()->withoutGlobalScopes()->count();
    }

    // R8
    public function test_a_paid_basis_schedule_advances_from_the_recorded_date(): void
    {
        $asset = $this->asset();
        $schedule = $this->schedule($asset, [
            'interval_type' => IntervalType::Month, 'interval_value' => 3, 'interval_basis' => IntervalBasis::PaidDate,
            'next_due_at' => '2026-11-10', 'last_maintained_at' => '2026-08-10',
        ]);
        $this->assertTrue($schedule->fresh()->is_active);
        $before = $schedule->fresh();

        $this->record($asset, '2026-10-20', '2026-11-10')->assertSessionHasNoErrors();

        $after = $schedule->fresh();
        $this->assertSame('2026-10-20', $after->last_maintained_at->toDateString());
        $this->assertSame('2027-01-20', $after->next_due_at->toDateString());
        $this->assertSame($before->interval_type, $after->interval_type);
        $this->assertSame($before->interval_value, $after->interval_value);
        $this->assertSame($before->interval_basis, $after->interval_basis);
        $this->assertSame($before->anchor_day, $after->anchor_day);
        $this->assertTrue($after->is_active);
        $this->assertNotNull($after->updated_by);
        $this->assertNotSame($before->updated_by, $after->updated_by);
        $this->assertSame(1, $this->rowCount());
    }

    // R9
    public function test_a_due_basis_schedule_keeps_the_anchor_and_does_not_chain_clamped_dates(): void
    {
        $asset = $this->asset();
        $schedule = $this->schedule($asset, [
            'interval_type' => IntervalType::Month, 'interval_value' => 1, 'interval_basis' => IntervalBasis::DueDate,
            'next_due_at' => '2026-01-31',
        ]);
        $this->assertSame(31, $schedule->fresh()->anchor_day);

        $this->record($asset, '2026-02-03', '2026-01-31')->assertSessionHasNoErrors();
        $this->assertSame('2026-02-28', $schedule->fresh()->next_due_at->toDateString());

        $this->record($asset, '2026-03-01', '2026-02-28')->assertSessionHasNoErrors();
        $after = $schedule->fresh();
        $this->assertSame('2026-03-31', $after->next_due_at->toDateString());
        $this->assertSame(31, $after->anchor_day);
        $this->assertSame('2026-03-01', $after->last_maintained_at->toDateString());
    }

    // R10
    /**
     * @return array<string, array{0: IntervalType}>
     */
    public static function catchUpTypes(): array
    {
        return ['bulan' => [IntervalType::Month], 'tanggal tetap bulanan' => [IntervalType::FixedMonthly]];
    }

    #[DataProvider('catchUpTypes')]
    public function test_a_late_due_basis_schedule_catches_up_to_the_first_date_after_the_record(IntervalType $type): void
    {
        $asset = $this->asset();
        $schedule = $this->schedule($asset, [
            'interval_type' => $type, 'interval_value' => 1, 'interval_basis' => IntervalBasis::DueDate,
            'next_due_at' => '2026-01-10',
        ]);
        $this->assertSame(10, $schedule->fresh()->anchor_day);

        $this->record($asset, '2026-04-15', '2026-01-10')->assertSessionHasNoErrors();

        $after = $schedule->fresh();
        $this->assertSame('2026-05-10', $after->next_due_at->toDateString());
        $this->assertTrue($after->next_due_at->toDateString() > $after->last_maintained_at->toDateString());
    }

    // R11
    public function test_a_once_schedule_finishes_and_is_deactivated_with_a_null_due_date(): void
    {
        $asset = $this->asset();
        $schedule = $this->schedule($asset, [
            'interval_type' => IntervalType::Once, 'interval_value' => null, 'interval_basis' => null,
            'next_due_at' => '2026-11-01',
        ]);
        $this->assertTrue($schedule->fresh()->is_active);

        $this->record($asset, '2026-10-20', '2026-11-01')->assertSessionHasNoErrors();

        $after = $schedule->fresh();
        $this->assertSame('2026-10-20', $after->last_maintained_at->toDateString());
        $this->assertNull($after->next_due_at);
        $this->assertFalse($after->is_active);
        $this->assertSame(0, AssetMaintenanceSchedule::query()->where('is_active', true)->whereNull('next_due_at')->count());
    }

    // R12
    public function test_without_the_checkbox_the_schedule_is_not_touched_at_all(): void
    {
        $asset = $this->asset();
        $schedule = $this->schedule($asset);
        $this->assertTrue($schedule->fresh()->is_active);
        $before = $schedule->fresh()->getAttributes();
        $this->travelTo(Carbon::parse('2026-10-26 12:00:00', 'Asia/Jakarta'));

        $this->record($asset, '2026-10-20', null, update: false)->assertSessionHasNoErrors();

        $this->assertSame(1, $this->rowCount());
        $this->assertSame($before, $schedule->fresh()->getAttributes());
    }

    // R13
    public function test_a_changed_schedule_is_a_conflict_with_a_toast_and_nothing_is_written(): void
    {
        $asset = $this->asset();
        $schedule = $this->schedule($asset, ['next_due_at' => '2026-11-30']);
        $before = $schedule->fresh()->getAttributes();

        $this->record($asset, '2026-10-20', '2026-11-01')
            ->assertStatus(303)
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast.type', 'info');

        $this->assertSame(0, $this->rowCount());
        $this->assertSame($before, $schedule->fresh()->getAttributes());
    }

    public function test_an_inactive_or_missing_schedule_refuses_the_checkbox(): void
    {
        $inactiveAsset = $this->asset();
        $inactive = $this->schedule($inactiveAsset, ['is_active' => false, 'next_due_at' => '2026-11-30']);
        $this->assertFalse($inactive->fresh()->is_active);
        $inactiveBefore = $inactive->fresh()->getAttributes();
        $noScheduleAsset = $this->asset();
        $this->assertNull($noScheduleAsset->maintenanceSchedule);

        $this->record($inactiveAsset, '2026-10-20', '2026-11-30')->assertSessionHasErrors('update_schedule');
        $this->record($noScheduleAsset, '2026-10-20', '2026-11-30')->assertSessionHasErrors('update_schedule');

        $this->assertSame(0, $this->rowCount());
        $this->assertSame($inactiveBefore, $inactive->fresh()->getAttributes());
        $this->assertSame(1, AssetMaintenanceSchedule::query()->count());
    }

    public function test_the_checkbox_without_an_expected_due_date_is_refused(): void
    {
        $asset = $this->asset();
        $this->schedule($asset);

        $this->record($asset, '2026-10-20', null)->assertSessionHasErrors('expected_next_due_at');

        $this->assertSame(0, $this->rowCount());
    }

    // R14
    public function test_a_record_older_than_the_stored_last_maintenance_cannot_move_the_schedule_back(): void
    {
        $asset = $this->asset();
        $schedule = $this->schedule($asset, ['next_due_at' => '2026-12-01', 'last_maintained_at' => '2026-09-01']);
        $this->assertSame('2026-09-01', $schedule->fresh()->last_maintained_at->toDateString());
        $before = $schedule->fresh()->getAttributes();

        $this->record($asset, '2026-08-15', '2026-12-01')->assertSessionHasErrors('maintenance_date');
        $this->assertSame(0, $this->rowCount());
        $this->assertSame($before, $schedule->fresh()->getAttributes());

        $this->record($asset, '2026-08-15', null, update: false)->assertSessionHasNoErrors();
        $this->assertSame(1, $this->rowCount());
        $this->assertSame($before, $schedule->fresh()->getAttributes());
    }

    // R15
    /**
     * @return array<string, array{0: IntervalType, 1: ?IntervalBasis}>
     */
    public static function everyIntervalAndBasis(): array
    {
        $cases = [];

        foreach (IntervalType::cases() as $type) {
            if ($type === IntervalType::Once) {
                $cases[$type->value] = [$type, null];

                continue;
            }

            foreach (IntervalBasis::cases() as $basis) {
                $cases["{$type->value} / {$basis->value}"] = [$type, $basis];
            }
        }

        return $cases;
    }

    #[DataProvider('everyIntervalAndBasis')]
    public function test_the_result_is_always_null_or_strictly_after_the_recorded_date(IntervalType $type, ?IntervalBasis $basis): void
    {
        $asset = $this->asset();
        $schedule = $this->schedule($asset, [
            'interval_type' => $type,
            'interval_value' => $type === IntervalType::Once ? null : 2,
            'interval_basis' => $basis,
            'next_due_at' => '2026-03-31',
        ]);
        $this->assertTrue($schedule->fresh()->is_active);

        app(MaintenanceRecorder::class)->record($asset, [
            'maintenance_date' => '2026-10-20',
            'master_work_type_id' => $this->workType->id,
            'update_schedule' => true,
            'expected_next_due_at' => '2026-03-31',
        ], null, null, User::factory()->create());

        $after = $schedule->fresh();
        $this->assertSame('2026-10-20', $after->last_maintained_at->toDateString());

        if ($type === IntervalType::Once) {
            $this->assertNull($after->next_due_at);
            $this->assertFalse($after->is_active);

            return;
        }

        $this->assertTrue($after->next_due_at->toDateString() > '2026-10-20', "{$type->value}: tenggat berikutnya harus setelah tanggal catat.");
        $this->assertTrue($after->is_active);
    }
}
