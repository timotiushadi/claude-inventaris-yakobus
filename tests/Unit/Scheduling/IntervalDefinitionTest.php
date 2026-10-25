<?php

namespace Tests\Unit\Scheduling;

use App\Enums\IntervalBasis;
use App\Enums\IntervalType;
use App\Exceptions\IntervalDefinitionException;
use App\Support\Scheduling\DueDateCalculator;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Checkpoint 6.2a (S2, S3) -- normalisasi definisi interval dan penurunan ulang
 * jangkar, dua aturan yang dulu tertulis di `ChildItemEditor` dan kini satu
 * tempat di mesin bersama (G-210). Murni tanpa database.
 */
class IntervalDefinitionTest extends TestCase
{
    public function test_once_drops_value_and_basis(): void
    {
        $this->assertSame(
            [IntervalType::Once, null, null],
            (new DueDateCalculator)->normalizeDefinition('once', 5, 'paid'),
        );
    }

    public function test_a_repeating_type_keeps_value_and_basis(): void
    {
        $this->assertSame(
            [IntervalType::Month, 3, IntervalBasis::DueDate],
            (new DueDateCalculator)->normalizeDefinition('month', '3', 'due'),
        );
    }

    /**
     * @return array<string, array{0: mixed, 1: mixed, 2: mixed, 3: string}>
     */
    public static function invalidDefinitions(): array
    {
        return [
            'nilai nol' => ['month', 0, 'due', IntervalDefinitionException::REASON_INVALID_INTERVAL],
            'nilai 101' => ['month', 101, 'due', IntervalDefinitionException::REASON_INVALID_INTERVAL],
            'basis kosong' => ['month', 3, null, IntervalDefinitionException::REASON_BASIS_REQUIRED],
        ];
    }

    #[DataProvider('invalidDefinitions')]
    public function test_an_invalid_definition_is_refused_with_its_reason(mixed $type, mixed $value, mixed $basis, string $reason): void
    {
        try {
            (new DueDateCalculator)->normalizeDefinition($type, $value, $basis);
            $this->fail('Definisi tidak sah seharusnya ditolak.');
        } catch (IntervalDefinitionException $e) {
            $this->assertSame($reason, $e->reason);
        }
    }

    /**
     * @return array<string, array{0: IntervalType, 1: string, 2: ?int, 3: bool, 4: array{day: ?int, month: ?int}}>
     */
    public static function anchors(): array
    {
        return [
            // Tabel D-1: jenis berganti, tenggat tetap.
            'bulanan 31 ke tahunan tetap, tenggat periode sudah dijepit' => [IntervalType::FixedYearly, '2026-02-28', 31, false, ['day' => 31, 'month' => 2]],
            'bulanan 31 ke tahunan' => [IntervalType::Year, '2026-01-31', 31, false, ['day' => 31, 'month' => 1]],
            'hari ke bulanan: hari dari periode terakhir' => [IntervalType::Month, '2026-03-17', null, false, ['day' => 17, 'month' => null]],
            'tahunan ke hari: tanpa jangkar' => [IntervalType::Day, '2026-03-17', 17, false, ['day' => null, 'month' => null]],
            // Tenggat berubah: jangkar lama tidak dipakai.
            'tenggat berubah menurunkan dari tenggat baru' => [IntervalType::Month, '2026-04-10', 31, true, ['day' => 10, 'month' => null]],
            // Perilaku lama: hari jangkar lama terisi tetap dipertahankan walau jenis lamanya tanpa jangkar.
            'jenis lama tanpa jangkar tetapi hari lama terisi' => [IntervalType::FixedYearly, '2026-06-05', 31, false, ['day' => 31, 'month' => 6]],
        ];
    }

    /**
     * @param  array{day: ?int, month: ?int}  $expected
     */
    #[DataProvider('anchors')]
    public function test_rederive_anchor(IntervalType $new, string $periodDue, ?int $oldDay, bool $dueChanged, array $expected): void
    {
        $this->assertSame(
            $expected,
            (new DueDateCalculator)->rederiveAnchor($new, CarbonImmutable::parse($periodDue), $oldDay, $dueChanged),
        );
    }
}
