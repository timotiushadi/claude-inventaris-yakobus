<?php

namespace Tests\Feature\PurchaseOrders;

use App\Enums\PurchaseOrderPaymentStatus;
use App\Enums\PurchaseOrderStatus;
use App\Exceptions\PurchaseOrderPaymentException;
use App\Models\PurchaseOrderPayment;
use App\Support\PurchaseOrders\Payments\PurchaseOrderPaymentRecorder;
use App\Support\PurchaseOrders\Payments\PurchaseOrderPaymentState;
use App\Support\PurchaseOrders\PurchaseOrderRules;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

/**
 * Checkpoint 6.11c, PU1 sampai PU9 -- aturan uang pembayaran PO tanpa float, `bc*`, maupun SUM SQL: perbandingan, pengurangan,
 * normalisasi nominal, format Rupiah, rumus status pembayaran dan jumlah terbayar. Murni (tanpa basis data); seluruh nilai uang
 * dibandingkan sebagai string dengan `assertSame`.
 */
class PurchaseOrderMoneyTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    private function entry(array $attributes): PurchaseOrderPayment
    {
        return (new PurchaseOrderPayment)->setRawAttributes($attributes, true);
    }

    private function reasonOf(callable $call): ?string
    {
        try {
            $call();
        } catch (PurchaseOrderPaymentException $e) {
            return $e->reason;
        }

        return 'NO-EXCEPTION';
    }

    public function test_pu1_compare_money_compares_whole_and_cents_separately_without_float(): void
    {
        $this->assertSame(1, PurchaseOrderRules::compareMoney('10.00', '9.99'));
        $this->assertSame(1, PurchaseOrderRules::compareMoney('100', '99.99'));
        $this->assertSame(-1, PurchaseOrderRules::compareMoney('9.99', '10'));
        $this->assertSame(0, PurchaseOrderRules::compareMoney('5.5', '5.50'));
        $this->assertSame(1, PurchaseOrderRules::compareMoney('1000000000000000000.00', '999999999999999999.99'));
    }

    public function test_pu2_compare_money_rejects_anything_that_is_not_an_unsigned_decimal_with_two_places(): void
    {
        foreach ([['1e3', '1'], ['-1', '0'], ['1.234', '1'], ['1', ' 1'], ['1', "1\n"], ['', '1'], ['1.', '1']] as [$a, $b]) {
            try {
                PurchaseOrderRules::compareMoney($a, $b);
                $this->fail("Seharusnya ditolak: [{$a}] [{$b}]");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_pu3_subtract_money_borrows_a_hundred_cents_and_refuses_a_negative_result(): void
    {
        $this->assertSame('9.99', PurchaseOrderRules::subtractMoney('10.00', '0.01'));
        $this->assertSame('999.70', PurchaseOrderRules::subtractMoney('1000.00', '0.30'));
        $this->assertSame('0.00', PurchaseOrderRules::subtractMoney('5', '5.00'));

        $this->expectException(LogicException::class);
        PurchaseOrderRules::subtractMoney('0.30', '1.00');
    }

    public function test_pu4_normalize_amount_accepts_only_positive_strings_with_at_most_two_decimals(): void
    {
        $this->assertSame('100.50', PurchaseOrderRules::normalizeAmount('100.5'));
        $this->assertSame('0.01', PurchaseOrderRules::normalizeAmount('0.01'));
        $this->assertSame('999999999999.99', PurchaseOrderRules::normalizeAmount('999999999999.99'));

        foreach (['0', '0.00', '-1', ' 100', '1.234', '1e3', 100, 100.5, null, ['1'], '1234567890123', "100\n", ''] as $bad) {
            $this->assertSame(PurchaseOrderPaymentException::REASON_AMOUNT_INVALID, $this->reasonOf(fn () => PurchaseOrderRules::normalizeAmount($bad)), var_export($bad, true));
        }
    }

    public function test_pu5_the_payment_status_follows_status_total_and_paid(): void
    {
        $evaluate = fn (PurchaseOrderStatus $po, string $total, string $paid, bool $has): ?PurchaseOrderPaymentStatus => PurchaseOrderPaymentState::evaluate($po, $total, $paid, $has);

        $this->assertSame(PurchaseOrderPaymentStatus::BelumDibayar, $evaluate(PurchaseOrderStatus::Terbit, '1000.00', '0.00', false));
        $this->assertSame(PurchaseOrderPaymentStatus::DibayarSebagian, $evaluate(PurchaseOrderStatus::Terbit, '1000.00', '0.01', true));
        $this->assertSame(PurchaseOrderPaymentStatus::DibayarSebagian, $evaluate(PurchaseOrderStatus::Terbit, '1000.00', '999.99', true));
        $this->assertSame(PurchaseOrderPaymentStatus::Lunas, $evaluate(PurchaseOrderStatus::Terbit, '1000.00', '1000.00', true));
        $this->assertSame(PurchaseOrderPaymentStatus::Lunas, $evaluate(PurchaseOrderStatus::Ditutup, '0.00', '0.00', false), 'Total 0,00 = Lunas.');
        $this->assertNull($evaluate(PurchaseOrderStatus::Draft, '1000.00', '0.00', false));
        $this->assertNull($evaluate(PurchaseOrderStatus::Dibatalkan, '1000.00', '0.00', false));
        $this->assertSame(PurchaseOrderPaymentStatus::DibayarSebagian, $evaluate(PurchaseOrderStatus::Dibatalkan, '1000.00', '300.00', true));
        $this->assertSame(PurchaseOrderPaymentStatus::BelumDibayar, $evaluate(PurchaseOrderStatus::Dibatalkan, '1000.00', '0.00', true), 'Dibatalkan dengan semua baris dibatalkan = Belum Dibayar.');
        $this->assertSame(PurchaseOrderPaymentStatus::Lunas, $evaluate(PurchaseOrderStatus::Selesai, '1000.00', '1000.01', true), 'Data lebih bayar dibaca Lunas, bukan galat.');
    }

    public function test_pu5_evaluate_entries_derives_paid_and_has_entries_itself(): void
    {
        $paid = $this->entry(['id' => 'a', 'amount' => '300.00', 'voids_payment_id' => null]);
        $void = $this->entry(['id' => 'b', 'amount' => null, 'voids_payment_id' => 'a']);
        $other = $this->entry(['id' => 'c', 'amount' => '1.00', 'voids_payment_id' => null]);

        $this->assertSame(PurchaseOrderPaymentStatus::BelumDibayar, PurchaseOrderPaymentState::evaluateEntries(PurchaseOrderStatus::Terbit, '1000.00', [$paid, $void]));
        $this->assertSame(PurchaseOrderPaymentStatus::DibayarSebagian, PurchaseOrderPaymentState::evaluateEntries(PurchaseOrderStatus::Terbit, '1000.00', [$paid, $void, $other]));
        $this->assertSame(PurchaseOrderPaymentStatus::DibayarSebagian, PurchaseOrderPaymentState::evaluateEntries(PurchaseOrderStatus::Dibatalkan, '1000.00', new \ArrayIterator([$paid])));
        $this->assertNull(PurchaseOrderPaymentState::evaluateEntries(PurchaseOrderStatus::Dibatalkan, '1000.00', []));
    }

    public function test_pu6_paid_total_ignores_voided_payments_and_void_rows(): void
    {
        $entries = [
            $this->entry(['id' => 'p1', 'amount' => '0.10', 'voids_payment_id' => null]),
            $this->entry(['id' => 'p2', 'amount' => '0.20', 'voids_payment_id' => null]),
            $this->entry(['id' => 'v2', 'amount' => null, 'voids_payment_id' => 'p2']),
            $this->entry(['id' => 'p3', 'amount' => '0.70', 'voids_payment_id' => null]),
        ];

        $this->assertSame('0.80', PurchaseOrderPaymentState::paidTotal($entries));
        $this->assertSame('0.00', PurchaseOrderPaymentState::paidTotal([]));
        $this->assertSame(4, PurchaseOrderPaymentState::entryCount($entries));
    }

    public function test_pu7_paid_total_fails_loudly_on_entries_missing_columns_or_of_an_impossible_shape(): void
    {
        foreach ([
            'tanpa voids_payment_id' => ['id' => 'a', 'amount' => '1.00'],
            'tanpa amount' => ['id' => 'a', 'voids_payment_id' => null],
            'tanpa id' => ['amount' => '1.00', 'voids_payment_id' => null],
            'tanpa nominal dan tanpa penunjuk' => ['id' => 'a', 'amount' => null, 'voids_payment_id' => null],
        ] as $label => $attributes) {
            try {
                PurchaseOrderPaymentState::paidTotal([$this->entry($attributes)]);
                $this->fail("Seharusnya LogicException: {$label}");
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_pu8_format_rupiah_matches_the_client_and_large_or_odd_values_are_handled(): void
    {
        $this->assertSame('Rp 0,05', PurchaseOrderRules::formatRupiah('0.05'));
        $this->assertSame('Rp 1.234.567,50', PurchaseOrderRules::formatRupiah('1234567.5'));
        $this->assertSame('Rp 1.000.000', PurchaseOrderRules::formatRupiah('1000000.00'));
        $this->assertSame('Rp 400', PurchaseOrderRules::formatRupiah('400.00'));
        $this->assertSame(0, PurchaseOrderRules::compareMoney('0010', '10.00'));

        $this->expectException(InvalidArgumentException::class);
        PurchaseOrderRules::subtractMoney('1000000000000000000.00', '1.00');
    }

    public function test_pu9_dates_and_notes_that_are_not_strings_are_handled_without_error(): void
    {
        foreach ([123, null, ['2026-10-15'], true, 20261015.0] as $bad) {
            $this->assertSame(PurchaseOrderPaymentException::REASON_PAID_ON_INVALID, $this->reasonOf(fn () => PurchaseOrderPaymentRecorder::normalizePaidOn($bad)), var_export($bad, true));
        }

        $this->assertNull(PurchaseOrderPaymentRecorder::normalizeNote(['catatan']));
        $this->assertNull(PurchaseOrderPaymentRecorder::normalizeNote(null));
        $this->assertNull(PurchaseOrderPaymentRecorder::normalizeNote("  \n "));
        $this->assertSame('catatan', PurchaseOrderPaymentRecorder::normalizeNote('  catatan '));
    }
}
