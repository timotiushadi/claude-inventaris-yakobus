<?php

namespace Tests\Feature\Transfers;

use App\Enums\GiftValuationPolicy;
use App\Enums\TaxGroup;
use App\Exceptions\GiftValuationException;
use App\Models\InterTenantGrantValuation;
use App\Support\Transfers\GiftValuationResolver;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/**
 * Resolver tunggal kebijakan nilai aset hasil hibah (checkpoint 5.6b, G-97, G-168 butir 5): opsi A
 * (`original_cost`, salin apa adanya) dan opsi B (`book_value`, belum final), konfigurasi, serta galat keras
 * untuk kebijakan tak dikenal. Tidak menyentuh basis data: potret nilai dibuat di memori.
 */
class GiftValuationResolverTest extends TestCase
{
    private GiftValuationResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();

        $this->resolver = new GiftValuationResolver;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function snapshot(array $overrides = []): InterTenantGrantValuation
    {
        return new InterTenantGrantValuation([
            'inter_tenant_transfer_id' => 'transfer-1',
            'purchase_price' => '1500000.00',
            'other_costs' => '25000.50',
            'acquisition_value' => '1525000.50',
            'acquired_day' => 15,
            'acquired_month' => 6,
            'acquired_year' => 2020,
            'useful_life_years' => 8,
            'tax_group' => 'II',
            'book_value_accounting' => '1525000.50',
            'book_value_tax' => '1400000.00',
            ...$overrides,
        ]);
    }

    private function policy(?string $value): void
    {
        config(['inventory.gift_valuation_policy' => $value]);
    }

    private function wib(string $date, string $time = '10:00:00'): CarbonImmutable
    {
        return CarbonImmutable::parse("{$date} {$time}", 'Asia/Jakarta');
    }

    // ---- konfigurasi ----

    public function test_the_default_policy_is_original_cost_when_the_key_is_unset_or_blank(): void
    {
        foreach ([null, '', '   '] as $value) {
            $this->policy($value);
            $this->assertSame(GiftValuationPolicy::OriginalCost, $this->resolver->policy());
        }
    }

    public function test_the_config_default_in_the_repository_is_original_cost(): void
    {
        $this->assertSame('original_cost', config('inventory.gift_valuation_policy'));
        $this->assertSame(GiftValuationPolicy::OriginalCost, $this->resolver->policy());
    }

    public function test_both_known_policies_are_read_with_surrounding_spaces_trimmed(): void
    {
        $this->policy(' book_value ');
        $this->assertSame(GiftValuationPolicy::BookValue, $this->resolver->policy());

        $this->policy('original_cost');
        $this->assertSame(GiftValuationPolicy::OriginalCost, $this->resolver->policy());
    }

    public function test_an_unknown_policy_throws_a_hard_error_and_never_falls_back_silently(): void
    {
        foreach (['Book_Value', 'bookvalue', 'opsi_b', '0'] as $value) {
            $this->policy($value);

            try {
                $this->resolver->resolve($this->snapshot(), $this->wib('2026-10-13'));
                $this->fail("Kebijakan [{$value}] seharusnya ditolak.");
            } catch (GiftValuationException $e) {
                $this->assertStringContainsString('GIFT_VALUATION_POLICY', $e->getMessage());
                $this->assertStringContainsString($value, $e->getMessage());
            }
        }
    }

    // ---- opsi A ----

    public function test_option_a_copies_everything_as_is(): void
    {
        $this->policy('original_cost');

        $value = $this->resolver->resolve($this->snapshot(), $this->wib('2026-10-13'));

        $this->assertSame(GiftValuationPolicy::OriginalCost, $value->policy);
        $this->assertSame('1500000.00', $value->purchasePrice);
        $this->assertSame('25000.50', $value->otherCosts);
        $this->assertSame('1525000.50', $value->acquisitionValue);
        $this->assertSame([15, 6, 2020], [$value->acquiredDay, $value->acquiredMonth, $value->acquiredYear]);
        $this->assertSame(8, $value->usefulLifeYears);
        $this->assertSame(TaxGroup::II, $value->taxGroup);
        $this->assertSame('1525000.50', $value->bookValueAccounting);
        $this->assertSame('1400000.00', $value->bookValueTax);
    }

    public function test_option_a_keeps_null_as_null_and_never_turns_it_into_zero(): void
    {
        $this->policy('original_cost');

        $value = $this->resolver->resolve($this->snapshot([
            'purchase_price' => null, 'other_costs' => null, 'acquisition_value' => null, 'useful_life_years' => null,
            'tax_group' => null, 'book_value_accounting' => null, 'book_value_tax' => null,
        ]), $this->wib('2026-10-13'));

        $this->assertNull($value->purchasePrice);
        $this->assertNull($value->otherCosts);
        $this->assertNull($value->acquisitionValue);
        $this->assertNull($value->usefulLifeYears);
        $this->assertNull($value->taxGroup);
        $this->assertNull($value->bookValueAccounting);
        $this->assertNull($value->bookValueTax);
    }

    public function test_option_a_ignores_the_received_date_entirely(): void
    {
        $this->policy('original_cost');

        $early = $this->resolver->resolve($this->snapshot(), $this->wib('2021-01-01'));
        $late = $this->resolver->resolve($this->snapshot(), $this->wib('2040-12-31'));

        $this->assertEquals($early, $late);
        $this->assertSame(2020, $late->acquiredYear);
    }

    // ---- opsi B ----

    public function test_option_b_turns_the_accounting_book_value_into_the_new_cost_and_resets_the_date(): void
    {
        $this->policy('book_value');

        $value = $this->resolver->resolve($this->snapshot(['book_value_accounting' => '900000.00']), $this->wib('2026-10-13'));

        $this->assertSame(GiftValuationPolicy::BookValue, $value->policy);
        $this->assertSame('900000.00', $value->purchasePrice);
        $this->assertSame('900000.00', $value->acquisitionValue);
        $this->assertNull($value->otherCosts);
        $this->assertSame('900000.00', $value->bookValueAccounting);
        // Nilai buku pajak baru = nilai buku pajak asli (default arsitek, belum final).
        $this->assertSame('1400000.00', $value->bookValueTax);
        $this->assertSame([13, 10, 2026], [$value->acquiredDay, $value->acquiredMonth, $value->acquiredYear]);
        $this->assertSame(TaxGroup::II, $value->taxGroup);
    }

    public function test_option_b_uses_the_wib_calendar_date_of_the_received_moment(): void
    {
        $this->policy('book_value');

        // 31 Desember 2026 pukul 20:00 UTC sudah 1 Januari 2027 di WIB.
        $value = $this->resolver->resolve($this->snapshot(), CarbonImmutable::parse('2026-12-31 20:00:00', 'UTC'));

        $this->assertSame([1, 1, 2027], [$value->acquiredDay, $value->acquiredMonth, $value->acquiredYear]);
    }

    public function test_option_b_rounds_the_remaining_life_up_to_whole_years(): void
    {
        $this->policy('book_value');

        // Diperoleh 15 Jun 2020, umur 8 tahun -> habis 15 Jun 2028. Dari 13 Okt 2026 sisa 1 tahun 8 bulan -> 2.
        $this->assertSame(2, $this->resolver->resolve($this->snapshot(), $this->wib('2026-10-13'))->usefulLifeYears);

        // 16 Jun 2026 -> sisa 1 tahun 364 hari -> dibulatkan ke atas -> 2.
        $this->assertSame(2, $this->resolver->resolve($this->snapshot(), $this->wib('2026-06-16'))->usefulLifeYears);

        // Tepat pada kelipatan tahun: 15 Jun 2026 -> habis 15 Jun 2028 = tepat 2 tahun -> 2 (tidak naik jadi 3).
        $this->assertSame(2, $this->resolver->resolve($this->snapshot(), $this->wib('2026-06-15'))->usefulLifeYears);

        // Sehari lewat kelipatan: 14 Jun 2026 -> 2 tahun 1 hari -> 3.
        $this->assertSame(3, $this->resolver->resolve($this->snapshot(), $this->wib('2026-06-14'))->usefulLifeYears);
    }

    public function test_option_b_clamps_the_remaining_life_to_at_least_one_year(): void
    {
        $this->policy('book_value');

        // Umur habis lama: diperoleh 2010, umur 5 -> sisa negatif -> 1.
        $expired = $this->snapshot(['acquired_year' => 2010, 'useful_life_years' => 5]);
        $this->assertSame(1, $this->resolver->resolve($expired, $this->wib('2026-10-13'))->usefulLifeYears);

        // Tepat habis hari ini -> 1. Besok habis -> 1.
        $edge = $this->snapshot(['acquired_day' => 13, 'acquired_month' => 10, 'acquired_year' => 2018, 'useful_life_years' => 8]);
        $this->assertSame(1, $this->resolver->resolve($edge, $this->wib('2026-10-13'))->usefulLifeYears);
        $this->assertSame(1, $this->resolver->resolve($edge, $this->wib('2026-10-12'))->usefulLifeYears);
    }

    public function test_option_b_handles_a_leap_day_acquisition_date(): void
    {
        $this->policy('book_value');

        // 29 Feb 2020 + 4 tahun = 29 Feb 2024; dari 28 Feb 2024 sisa 1 hari -> 1.
        $snapshot = $this->snapshot(['acquired_day' => 29, 'acquired_month' => 2, 'acquired_year' => 2020, 'useful_life_years' => 4]);
        $this->assertSame(1, $this->resolver->resolve($snapshot, $this->wib('2024-02-28'))->usefulLifeYears);

        // Umur 5 tahun -> habis 28 Feb 2025 (tanpa limpahan); dari 29 Feb 2024 tepat 1 tahun -> 1.
        $five = $this->snapshot(['acquired_day' => 29, 'acquired_month' => 2, 'acquired_year' => 2020, 'useful_life_years' => 5]);
        $this->assertSame(1, $this->resolver->resolve($five, $this->wib('2024-02-29'))->usefulLifeYears);
    }

    public function test_option_b_keeps_nulls_null(): void
    {
        $this->policy('book_value');

        $value = $this->resolver->resolve($this->snapshot([
            'book_value_accounting' => null, 'book_value_tax' => null, 'useful_life_years' => null, 'tax_group' => null,
        ]), $this->wib('2026-10-13'));

        $this->assertNull($value->purchasePrice);
        $this->assertNull($value->acquisitionValue);
        $this->assertNull($value->bookValueAccounting);
        $this->assertNull($value->bookValueTax);
        $this->assertNull($value->usefulLifeYears);
        $this->assertNull($value->taxGroup);
        $this->assertSame(2026, $value->acquiredYear);
    }

    public function test_option_b_refuses_to_guess_a_remaining_life_from_an_incomplete_acquisition_date(): void
    {
        $this->policy('book_value');

        $this->expectException(GiftValuationException::class);
        $this->resolver->resolve($this->snapshot(['acquired_day' => null, 'acquired_month' => null]), $this->wib('2026-10-13'));
    }

    public function test_option_b_with_no_life_does_not_need_the_acquisition_date(): void
    {
        $this->policy('book_value');

        $value = $this->resolver->resolve($this->snapshot(['acquired_day' => null, 'acquired_month' => null, 'useful_life_years' => null]), $this->wib('2026-10-13'));

        $this->assertNull($value->usefulLifeYears);
    }

    public function test_switching_the_policy_changes_the_result_without_touching_the_caller(): void
    {
        $snapshot = $this->snapshot(['book_value_accounting' => '900000.00']);

        $this->policy('original_cost');
        $a = $this->resolver->resolve($snapshot, $this->wib('2026-10-13'));
        $this->policy('book_value');
        $b = $this->resolver->resolve($snapshot, $this->wib('2026-10-13'));

        $this->assertSame('1525000.50', $a->acquisitionValue);
        $this->assertSame('900000.00', $b->acquisitionValue);
        $this->assertSame(2020, $a->acquiredYear);
        $this->assertSame(2026, $b->acquiredYear);
    }

    public function test_an_unknown_tax_group_code_in_the_snapshot_fails_loudly_instead_of_becoming_null(): void
    {
        $this->policy('original_cost');

        $this->expectException(GiftValuationException::class);
        $this->expectExceptionMessage('kelompok pajak tidak dikenal');

        $this->resolver->resolve($this->snapshot(['tax_group' => 'IX']), $this->wib('2026-10-13'));
    }

    public function test_a_missing_tax_group_stays_null(): void
    {
        $this->policy('original_cost');

        $this->assertNull($this->resolver->resolve($this->snapshot(['tax_group' => null]), $this->wib('2026-10-13'))->taxGroup);
    }
}
