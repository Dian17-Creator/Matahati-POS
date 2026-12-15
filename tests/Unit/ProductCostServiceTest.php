<?php

namespace Tests\Unit;

use App\Services\ProductCostService;
use PHPUnit\Framework\TestCase;

class ProductCostServiceTest extends TestCase
{
    public function test_weighted_average_combines_old_stock_and_new_purchase(): void
    {
        $this->assertSame(31350.0, ProductCostService::weightedAverage(10, 30880, 10, 31820));
    }

    public function test_weighted_average_uses_new_cost_when_stock_is_empty_or_negative(): void
    {
        $this->assertSame(31820.0, ProductCostService::weightedAverage(0, 30880, 10, 31820));
        $this->assertSame(31820.0, ProductCostService::weightedAverage(-5, 30880, 10, 31820));
    }

    public function test_weighted_average_keeps_old_cost_when_nothing_received(): void
    {
        $this->assertSame(30880.0, ProductCostService::weightedAverage(10, 30880, 0, 0));
    }

    public function test_bonus_items_are_allocated_so_total_equals_amount_paid(): void
    {
        $lines = [
            'a' => ['qty' => 10, 'cost' => 30000],
            'b' => ['qty' => 2, 'cost' => 0, 'reference_cost' => 30000],
        ];

        $costs = ProductCostService::allocateUnitCosts($lines);

        $this->assertEqualsWithDelta(300000, ($costs['a'] * 10) + ($costs['b'] * 2), 1);
        $this->assertEqualsWithDelta(25000, $costs['a'], 0.01);
        $this->assertGreaterThan(0, $costs['b']);
    }

    public function test_bonus_without_reference_uses_average_paid_cost(): void
    {
        $lines = [
            'a' => ['qty' => 10, 'cost' => 30000],
            'b' => ['qty' => 10, 'cost' => 0],
        ];

        $costs = ProductCostService::allocateUnitCosts($lines);

        $this->assertEqualsWithDelta(15000, $costs['a'], 0.01);
        $this->assertEqualsWithDelta(15000, $costs['b'], 0.01);
    }

    public function test_zero_method_leaves_bonus_at_zero(): void
    {
        $lines = [
            'a' => ['qty' => 10, 'cost' => 30000],
            'b' => ['qty' => 2, 'cost' => 0],
        ];

        $costs = ProductCostService::allocateUnitCosts($lines, ProductCostService::BONUS_ZERO);

        $this->assertSame(30000.0, $costs['a']);
        $this->assertSame(0.0, $costs['b']);
    }
}
