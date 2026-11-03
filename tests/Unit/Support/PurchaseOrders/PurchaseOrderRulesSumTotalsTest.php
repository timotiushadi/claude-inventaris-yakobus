<?php

namespace Tests\Unit\Support\PurchaseOrders;

use App\Support\PurchaseOrders\PurchaseOrderRules;
use PHPUnit\Framework\TestCase;

/**
 * Checkpoint 6.5b, P6 -- aturan uang: {@see PurchaseOrderRules::sumTotals()} menjumlah string desimal `decimal(18,2)`
 * tanpa float dan tanpa meluap, termasuk di batas maksimum (100 baris bernilai maksimum melewati `PHP_INT_MAX`
 * bila dijumlah dalam sen).
 */
class PurchaseOrderRulesSumTotalsTest extends TestCase
{
    public function test_it_sums_decimal_strings_exactly_and_carries_the_cents(): void
    {
        $this->assertSame('4500001.51', PurchaseOrderRules::sumTotals(['1500000.50', '1500000.50', '1500000.50', '0.01']));
        $this->assertSame('1.00', PurchaseOrderRules::sumTotals(['0.99', '0.01']));
        $this->assertSame('0.00', PurchaseOrderRules::sumTotals([]));
        $this->assertSame('12.30', PurchaseOrderRules::sumTotals(['12.3']));
    }

    public function test_it_does_not_overflow_at_the_maximum_of_one_hundred_maximum_lines(): void
    {
        // 9999899999999900.01 dalam sen = 999989999999990001; 100 baris = ~1e20 > PHP_INT_MAX (9,22e18).
        $values = array_fill(0, 100, '9999899999999900.01');

        $this->assertGreaterThan(PHP_INT_MAX, 100 * PurchaseOrderRules::cents('9999899999999900.01') + 0.0);
        $this->assertSame('999989999999990001.00', PurchaseOrderRules::sumTotals($values));
    }

    public function test_the_result_is_always_a_string(): void
    {
        $this->assertIsString(PurchaseOrderRules::sumTotals(['1.00']));
        $this->assertIsString(PurchaseOrderRules::sumTotals([]));
    }
}
