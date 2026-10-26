<?php

namespace Tests\Unit\Scheduling;

use App\Enums\IntervalBasis;
use App\Enums\IntervalType;
use App\Exceptions\IntervalDefinitionException;
use App\Support\Scheduling\DueDateCalculator;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

/**
 * Checkpoint 6.3a (R17, K4) -- `DueDateCalculator::nextAfter()`: tenggat berikutnya yang STRICT
 * setelah tanggal pencatatan. Test unit murni, tanpa database dan tanpa jam mesin.
 */
class DueDateCalculatorNextAfterTest extends TestCase
{
    private function after(IntervalType $type, int $value, IntervalBasis $basis, string $due, string $recorded, ?int $day = null, ?int $month = null, int $maxSteps = DueDateCalculator::MAX_CATCH_UP_STEPS): ?string
    {
        return (new DueDateCalculator)->nextAfter(
            $type,
            $value,
            $basis,
            CarbonImmutable::parse($due),
            CarbonImmutable::parse($recorded),
            $day,
            $month,
            $maxSteps,
        )?->toDateString();
    }

    public function test_one_step_is_enough_when_the_first_result_is_already_after_the_record(): void
    {
        $this->assertSame('2026-02-10', $this->after(IntervalType::Month, 1, IntervalBasis::DueDate, '2026-01-10', '2025-12-01', 10));
    }

    public function test_a_schedule_late_by_three_periods_catches_up(): void
    {
        $this->assertSame('2026-05-10', $this->after(IntervalType::Month, 1, IntervalBasis::DueDate, '2026-01-10', '2026-04-15', 10));
    }

    public function test_a_result_equal_to_the_record_date_is_not_enough(): void
    {
        // Hari 14 + 1 = hari 15 = tanggal catat: belum STRICT setelahnya, jadi maju satu hari lagi.
        $this->assertSame('2026-04-16', $this->after(IntervalType::Day, 1, IntervalBasis::DueDate, '2026-04-14', '2026-04-15'));
    }

    public function test_fixed_yearly_catches_up_year_by_year(): void
    {
        $this->assertSame('2027-03-10', $this->after(IntervalType::FixedYearly, 1, IntervalBasis::DueDate, '2025-03-10', '2026-06-01', 10, 3));
    }

    public function test_the_paid_basis_counts_from_the_record_date_without_extra_steps(): void
    {
        $this->assertSame('2027-01-20', $this->after(IntervalType::Month, 3, IntervalBasis::PaidDate, '2026-11-10', '2026-10-20'));
    }

    public function test_the_clamped_anchor_is_not_chained_while_catching_up(): void
    {
        // Jangkar 31: 31 Jan -> 28 Feb -> 31 Mar (bukan 28 Mar).
        $this->assertSame('2026-03-31', $this->after(IntervalType::Month, 1, IntervalBasis::DueDate, '2026-01-31', '2026-03-01', 31));
    }

    public function test_once_has_no_next_date(): void
    {
        $this->assertNull((new DueDateCalculator)->nextAfter(
            IntervalType::Once, 1, IntervalBasis::DueDate, CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-06-01'),
        ));
    }

    public function test_the_step_limit_raises_the_unreachable_exception(): void
    {
        try {
            $this->after(IntervalType::Day, 1, IntervalBasis::DueDate, '2026-01-01', '2026-12-31', maxSteps: 3);
            $this->fail('Batas langkah seharusnya dilampaui.');
        } catch (IntervalDefinitionException $e) {
            $this->assertSame(IntervalDefinitionException::REASON_DATE_UNREACHABLE, $e->reason);
        }
    }

    public function test_a_result_beyond_2099_raises_the_unreachable_exception(): void
    {
        $this->expectException(IntervalDefinitionException::class);

        $this->after(IntervalType::Year, 1, IntervalBasis::DueDate, '2099-06-01', '2099-12-31', 1, 6);
    }
}
