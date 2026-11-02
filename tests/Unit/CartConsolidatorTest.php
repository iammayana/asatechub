<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\CartConsolidator;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class CartConsolidatorTest extends TestCase
{
    public function test_consolidates_duplicate_product_ids_and_sums_quantities(): void
    {
        $input = [
            ['product_id' => 3, 'quantity' => 1],
            ['product_id' => 1, 'quantity' => 2],
            ['product_id' => 3, 'quantity' => 4],
            ['product_id' => 1, 'quantity' => 1],
            ['product_id' => 2, 'quantity' => 5],
        ];

        $result = CartConsolidator::consolidate($input);

        // Result must be sorted ascending by product_id
        $this->assertSame([1, 2, 3], array_keys($result));

        $this->assertSame(3, $result[1]['quantity']); // 2 + 1
        $this->assertSame(5, $result[2]['quantity']); // 5
        $this->assertSame(5, $result[3]['quantity']); // 1 + 4
    }

    public function test_handles_empty_cart(): void
    {
        $this->assertSame([], CartConsolidator::consolidate([]));
    }

    public function test_rejects_invalid_product_id(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CartConsolidator::consolidate([
            ['product_id' => -1, 'quantity' => 1],
        ]);
    }

    public function test_rejects_zero_or_negative_quantity(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CartConsolidator::consolidate([
            ['product_id' => 1, 'quantity' => 0],
        ]);
    }
}
