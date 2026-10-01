<?php

namespace Tests\Unit\ChildItems;

use App\Enums\IntervalBasis;
use App\Enums\IntervalType;
use App\Support\Assets\ChildItems\DueDateCalculator;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Checkpoint 4.5a -- rumus tenggat berikutnya Tipe A (BR-35). Test unit murni,
 * tanpa database dan tanpa jam mesin.
 */
class DueDateCalculatorTest extends TestCase
{
    /**
     * @return array<string, array{0: IntervalType, 1: int, 2: IntervalBasis, 3: string, 4: string, 5: ?int, 6: ?int, 7: string}>
     */
    public static function cases(): array
    {
        $day = IntervalType::Day;
        $week = IntervalType::Week;
        $month = IntervalType::Month;
        $year = IntervalType::Year;
        $fm = IntervalType::FixedMonthly;
        $fy = IntervalType::FixedYearly;
        $due = IntervalBasis::DueDate;
        $paid = IntervalBasis::PaidDate;

        // [tipe, N, basis, tenggat, bayar, jangkar hari, jangkar bulan, hasil]
        return [
            'hari, basis tenggat' => [$day, 10, $due, '2026-03-17', '2026-03-25', null, null, '2026-03-27'],
            'hari, basis bayar' => [$day, 10, $paid, '2026-03-17', '2026-03-25', null, null, '2026-04-04'],
            'minggu, basis tenggat' => [$week, 2, $due, '2026-03-17', '2026-03-25', null, null, '2026-03-31'],
            'minggu, basis bayar' => [$week, 2, $paid, '2026-03-17', '2026-03-25', null, null, '2026-04-08'],
            'bulan 6, basis tenggat, bayar terlambat' => [$month, 6, $due, '2026-03-17', '2026-05-01', null, null, '2026-09-17'],
            'bulan 6, basis bayar, bayar terlambat' => [$month, 6, $paid, '2026-03-17', '2026-05-01', null, null, '2026-11-01'],
            'bulan 6, basis bayar, bayar lebih awal' => [$month, 6, $paid, '2026-03-17', '2026-03-01', null, null, '2026-09-01'],
            'tahun, basis tenggat' => [$year, 1, $due, '2026-03-17', '2026-03-25', null, null, '2027-03-17'],
            'tahun 5, basis bayar' => [$year, 5, $paid, '2026-03-17', '2026-03-25', null, null, '2031-03-25'],
            'jepit 31 Jan + 1 bulan, tahun biasa' => [$month, 1, $due, '2026-01-31', '2026-01-31', null, null, '2026-02-28'],
            'jepit 31 Jan + 1 bulan, kabisat 2028' => [$month, 1, $due, '2028-01-31', '2028-01-31', null, null, '2028-02-29'],
            'jepit 31 Mar + 1 bulan' => [$month, 1, $due, '2026-03-31', '2026-03-31', null, null, '2026-04-30'],
            'jepit 29 Feb 2028 + 1 tahun' => [$year, 1, $due, '2028-02-29', '2028-02-29', null, null, '2029-02-28'],
            'jepit 29 Feb 2028 + 4 tahun' => [$year, 4, $due, '2028-02-29', '2028-02-29', null, null, '2032-02-29'],

            'bulanan tgl 15, N=1, tenggat 15 Okt, bayar 12 Okt' => [$fm, 1, $due, '2026-10-15', '2026-10-12', 15, null, '2026-11-15'],
            'bulanan tgl 15, N=1, tenggat 15 Okt, bayar 20 Nov (basis tenggat)' => [$fm, 1, $due, '2026-10-15', '2026-11-20', 15, null, '2026-11-15'],
            'bulanan tgl 15, basis bayar, bayar 12 Okt' => [$fm, 1, $paid, '2026-10-15', '2026-10-12', 15, null, '2026-11-15'],
            'bulanan tgl 15, basis bayar, bayar 20 Okt' => [$fm, 1, $paid, '2026-10-15', '2026-10-20', 15, null, '2026-11-15'],
            'bulanan tgl 15, basis bayar, bayar 20 Nov' => [$fm, 1, $paid, '2026-10-15', '2026-11-20', 15, null, '2026-12-15'],
            'bulanan tgl 15, N=3' => [$fm, 3, $due, '2026-10-15', '2026-10-15', 15, null, '2027-01-15'],
            'bulanan tgl 15, tenggat bukan tanggal jangkar' => [$fm, 1, $due, '2026-10-10', '2026-10-10', 15, null, '2026-10-15'],
            'bulanan tgl 31, tahun biasa, setelah Jan' => [$fm, 1, $due, '2026-01-31', '2026-01-31', 31, null, '2026-02-28'],
            'bulanan tgl 31, kabisat, setelah Jan' => [$fm, 1, $due, '2028-01-31', '2028-01-31', 31, null, '2028-02-29'],
            'bulanan tgl 31, setelah Mar menjadi 30 Apr' => [$fm, 1, $due, '2026-03-31', '2026-03-31', 31, null, '2026-04-30'],
            'bulanan tgl 31, jangkar tidak bergeser setelah Apr' => [$fm, 1, $due, '2026-04-30', '2026-04-30', 31, null, '2026-05-31'],
            'bulanan tgl 31, N=3 dari 28 Feb' => [$fm, 3, $due, '2026-02-28', '2026-02-28', 31, null, '2026-05-31'],
            'bulanan tgl 31, N=2 dari 15 Jan (kemunculan pertama 31 Jan, lalu +1 bulan)' => [$fm, 2, $due, '2026-01-15', '2026-01-15', 31, null, '2026-02-28'],

            'tahunan 15 Jan, N=1' => [$fy, 1, $due, '2026-01-15', '2026-01-15', 15, 1, '2027-01-15'],
            'tahunan 15 Jan, N=2' => [$fy, 2, $due, '2026-01-15', '2026-01-15', 15, 1, '2028-01-15'],
            'tahunan 15 Jan, tenggat sebelum jangkar tahun itu' => [$fy, 1, $due, '2026-01-10', '2026-01-10', 15, 1, '2026-01-15'],
            'tahunan 29 Feb, dari kabisat ke tahun biasa' => [$fy, 1, $due, '2028-02-29', '2028-02-29', 29, 2, '2029-02-28'],
            'tahunan 29 Feb, dari tahun biasa ke kabisat' => [$fy, 1, $due, '2027-02-28', '2027-02-28', 29, 2, '2028-02-29'],
            'tahunan 29 Feb, jangkar tidak bergeser N=2 dari 2026' => [$fy, 2, $due, '2026-02-28', '2026-02-28', 29, 2, '2028-02-29'],
            'tahunan 15 Jan, basis bayar terlambat melewati jangkar berikutnya' => [$fy, 1, $paid, '2026-01-15', '2027-02-01', 15, 1, '2028-01-15'],
            'tahunan 15 Jan, basis bayar lebih awal' => [$fy, 1, $paid, '2026-01-15', '2025-12-20', 15, 1, '2027-01-15'],

            'sekali saja' => [IntervalType::Once, 1, $due, '2026-03-17', '2026-03-25', null, null, ''],
        ];
    }

    #[DataProvider('cases')]
    public function test_next_due_date(
        IntervalType $type,
        int $value,
        IntervalBasis $basis,
        string $due,
        string $paid,
        ?int $anchorDay,
        ?int $anchorMonth,
        string $expected,
    ): void {
        $result = (new DueDateCalculator)->next(
            $type, $value, $basis, CarbonImmutable::parse($due), CarbonImmutable::parse($paid), $anchorDay, $anchorMonth,
        );

        if ($expected === '') {
            $this->assertNull($result);

            return;
        }

        $this->assertSame($expected, $result->toDateString());
        $this->assertSame('00:00:00', $result->format('H:i:s'));
    }

    public function test_once_ignores_an_invalid_value(): void
    {
        $result = (new DueDateCalculator)->next(
            IntervalType::Once, 0, IntervalBasis::DueDate, CarbonImmutable::parse('2026-03-17'), CarbonImmutable::parse('2026-03-25'),
        );

        $this->assertNull($result);
    }

    /**
     * @return array<string, array{0: int}>
     */
    public static function invalidValues(): array
    {
        return ['nol' => [0], 'negatif' => [-1], 'seratus satu' => [101]];
    }

    #[DataProvider('invalidValues')]
    public function test_a_value_outside_one_to_one_hundred_is_refused(int $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new DueDateCalculator)->next(
            IntervalType::Month, $value, IntervalBasis::DueDate, CarbonImmutable::parse('2026-03-17'), CarbonImmutable::parse('2026-03-25'),
        );
    }

    public function test_the_boundary_values_one_and_one_hundred_are_accepted(): void
    {
        $calculator = new DueDateCalculator;
        $due = CarbonImmutable::parse('2026-03-17');

        $this->assertSame('2026-03-18', $calculator->next(IntervalType::Day, 1, IntervalBasis::DueDate, $due, $due)->toDateString());
        $this->assertSame('2126-03-17', $calculator->next(IntervalType::Year, 100, IntervalBasis::DueDate, $due, $due)->toDateString());
    }

    /**
     * @return array<string, array{0: IntervalType, 1: ?int, 2: ?int}>
     */
    public static function invalidAnchors(): array
    {
        return [
            'bulanan tanpa jangkar hari' => [IntervalType::FixedMonthly, null, null],
            'bulanan hari 0' => [IntervalType::FixedMonthly, 0, null],
            'bulanan hari 32' => [IntervalType::FixedMonthly, 32, null],
            'tahunan tanpa jangkar hari' => [IntervalType::FixedYearly, null, 1],
            'tahunan tanpa jangkar bulan' => [IntervalType::FixedYearly, 15, null],
            'tahunan bulan 0' => [IntervalType::FixedYearly, 15, 0],
            'tahunan bulan 13' => [IntervalType::FixedYearly, 15, 13],
        ];
    }

    #[DataProvider('invalidAnchors')]
    public function test_a_missing_or_invalid_anchor_is_refused(IntervalType $type, ?int $day, ?int $month): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new DueDateCalculator)->next(
            $type, 1, IntervalBasis::DueDate, CarbonImmutable::parse('2026-03-17'), CarbonImmutable::parse('2026-03-25'), $day, $month,
        );
    }

    public function test_the_time_of_day_of_the_input_is_dropped(): void
    {
        $result = (new DueDateCalculator)->next(
            IntervalType::Day, 1, IntervalBasis::PaidDate,
            CarbonImmutable::parse('2026-03-17 08:00:00'), CarbonImmutable::parse('2026-03-25 23:59:59'),
        );

        $this->assertSame('2026-03-26 00:00:00', $result->format('Y-m-d H:i:s'));
    }

    /**
     * Mengikuti beberapa periode berurutan: tenggat tiap periode menjadi dasar
     * periode berikutnya, jangkar tetap yang disimpan sejak tenggat pertama.
     *
     * @return list<string>
     */
    private function chain(IntervalType $type, int $value, string $first, int $periods, ?int $anchorDay, ?int $anchorMonth): array
    {
        $calculator = new DueDateCalculator;
        $due = CarbonImmutable::parse($first);
        $dates = [];

        for ($i = 0; $i < $periods; $i++) {
            // dibayar tepat pada tenggat; basis tenggat tidak peduli tanggal bayar
            $due = $calculator->next($type, $value, IntervalBasis::DueDate, $due, $due, $anchorDay, $anchorMonth);
            $dates[] = $due->toDateString();
        }

        return $dates;
    }

    public function test_a_monthly_chain_from_the_31st_does_not_drift(): void
    {
        $this->assertSame(
            ['2026-02-28', '2026-03-31', '2026-04-30', '2026-05-31', '2026-06-30', '2026-07-31'],
            $this->chain(IntervalType::Month, 1, '2026-01-31', 6, 31, null),
        );
    }

    public function test_a_monthly_chain_in_a_leap_year_reaches_the_29th_of_february(): void
    {
        $this->assertSame(
            ['2028-02-29', '2028-03-31', '2028-04-30'],
            $this->chain(IntervalType::Month, 1, '2028-01-31', 3, 31, null),
        );
    }

    public function test_a_two_monthly_chain_from_the_31st_does_not_drift(): void
    {
        $this->assertSame(
            ['2026-03-31', '2026-05-31', '2026-07-31', '2026-09-30'],
            $this->chain(IntervalType::Month, 2, '2026-01-31', 4, 31, null),
        );
    }

    public function test_a_yearly_chain_from_29_february_returns_to_the_29th_in_the_next_leap_year(): void
    {
        $this->assertSame(
            ['2029-02-28', '2030-02-28', '2031-02-28', '2032-02-29', '2033-02-28'],
            $this->chain(IntervalType::Year, 1, '2028-02-29', 5, 29, 2),
        );
    }

    public function test_a_four_yearly_step_from_29_february_lands_on_the_29th(): void
    {
        $this->assertSame(['2032-02-29'], $this->chain(IntervalType::Year, 4, '2028-02-29', 1, 29, 2));
    }

    public function test_without_a_stored_anchor_the_day_of_the_due_date_is_the_anchor(): void
    {
        $calculator = new DueDateCalculator;
        $due = CarbonImmutable::parse('2026-01-31');

        $this->assertSame('2026-02-28', $calculator->next(IntervalType::Month, 1, IntervalBasis::DueDate, $due, $due)->toDateString());
        // tanpa jangkar tersimpan, tenggat yang sudah dijepit menjadi jangkar baru (itulah sebab jangkar wajib disimpan)
        $clamped = CarbonImmutable::parse('2026-02-28');
        $this->assertSame('2026-03-28', $calculator->next(IntervalType::Month, 1, IntervalBasis::DueDate, $clamped, $clamped)->toDateString());
    }

    public function test_the_paid_date_basis_ignores_the_stored_anchor(): void
    {
        // jangkar 31 diabaikan; tanggal bayar 15 Feb + 1 bulan = 15 Mar
        $result = (new DueDateCalculator)->next(
            IntervalType::Month, 1, IntervalBasis::PaidDate,
            CarbonImmutable::parse('2026-01-31'), CarbonImmutable::parse('2026-02-15'), 31, null,
        );

        $this->assertSame('2026-03-15', $result->toDateString());
    }

    public function test_a_relative_interval_on_the_paid_basis_may_move_the_due_date_back(): void
    {
        // Keputusan K-3: bayar lebih awal dari tenggat memundurkan tenggat berikutnya.
        $result = (new DueDateCalculator)->next(
            IntervalType::Month, 6, IntervalBasis::PaidDate,
            CarbonImmutable::parse('2026-03-17'), CarbonImmutable::parse('2026-03-01'),
        );

        $this->assertSame('2026-09-01', $result->toDateString());
    }

    /**
     * @return array<string, array{0: IntervalType, 1: string, 2: ?int, 3: ?int}>
     */
    public static function anchors(): array
    {
        return [
            'bulanan tetap' => [IntervalType::FixedMonthly, '2026-01-31', 31, null],
            'bulan' => [IntervalType::Month, '2026-01-31', 31, null],
            'tahunan tetap' => [IntervalType::FixedYearly, '2028-02-29', 29, 2],
            'tahun' => [IntervalType::Year, '2028-02-29', 29, 2],
            'hari' => [IntervalType::Day, '2026-01-31', null, null],
            'minggu' => [IntervalType::Week, '2026-01-31', null, null],
            'sekali saja' => [IntervalType::Once, '2026-01-31', null, null],
        ];
    }

    #[DataProvider('anchors')]
    public function test_derive_anchor(IntervalType $type, string $due, ?int $day, ?int $month): void
    {
        $this->assertSame(
            ['day' => $day, 'month' => $month],
            (new DueDateCalculator)->deriveAnchor($type, CarbonImmutable::parse($due)),
        );
    }

    public function test_an_invalid_optional_anchor_on_month_or_year_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new DueDateCalculator)->next(
            IntervalType::Year, 1, IntervalBasis::DueDate,
            CarbonImmutable::parse('2026-03-17'), CarbonImmutable::parse('2026-03-17'), 15, 13,
        );
    }
}
