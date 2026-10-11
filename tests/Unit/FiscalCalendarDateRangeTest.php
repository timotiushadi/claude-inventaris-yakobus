<?php

namespace Tests\Unit;

use App\Support\Assets\ChildItems\ChildItemRules;
use App\Support\Assets\FiscalCalendar;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Satu aturan rentang tanggal 2000-01-01 sampai 2099-12-31 (checkpoint 5.4a):
 * dipakai Item Anak, peminjaman, dan pengembalian lewat FiscalCalendar.
 */
class FiscalCalendarDateRangeTest extends TestCase
{
    /**
     * @return array<string, array{string, bool}>
     */
    public static function rangeCases(): array
    {
        return [
            'batas bawah sah' => ['2000-01-01', true],
            'sehari sebelum batas bawah' => ['1999-12-31', false],
            'batas atas sah' => ['2099-12-31', true],
            'hari setelah batas atas' => ['2100-01-01', false],
            'tengah rentang' => ['2026-10-11', true],
        ];
    }

    #[DataProvider('rangeCases')]
    public function test_the_supported_range_is_inclusive_of_both_boundary_days(string $date, bool $expected): void
    {
        $this->assertSame($expected, FiscalCalendar::isWithinSupportedRange($date));
    }

    public function test_child_item_rules_share_the_same_bounds(): void
    {
        $this->assertSame(FiscalCalendar::DATE_AFTER, ChildItemRules::DATE_AFTER);
        $this->assertSame(FiscalCalendar::DATE_BEFORE, ChildItemRules::DATE_BEFORE);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function strictCases(): array
    {
        return [
            'tanggal nyata' => ['2026-10-11', true],
            'kabisat nyata' => ['2028-02-29', true],
            'kabisat palsu' => ['2026-02-29', false],
            '30 Februari' => ['2026-02-30', false],
            'bulan 13' => ['2026-13-01', false],
            'tanpa nol di depan' => ['2026-1-5', false],
            'bentuk lain' => ['11/10/2026', false],
            'kosong' => ['', false],
            'berisi jam' => ['2026-10-11 10:00:00', false],
        ];
    }

    #[DataProvider('strictCases')]
    public function test_strict_parsing_accepts_only_real_calendar_dates(string $date, bool $valid): void
    {
        $parsed = FiscalCalendar::parseStrictDate($date);

        $this->assertSame($valid, $parsed !== null);

        if ($parsed !== null) {
            $this->assertSame($date, $parsed->format('Y-m-d'));
            $this->assertSame(FiscalCalendar::TIMEZONE, $parsed->getTimezone()->getName());
        }
    }
}
