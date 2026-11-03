<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Product;
use App\Models\StockCount;
use App\Models\StockCountItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockCountItem>
 */
class StockCountItemFactory extends Factory
{
    protected $model = StockCountItem::class;

    public function definition(): array
    {
        $snapshotOnHand = fake()->numberBetween(5, 50);
        $countedQuantity = $snapshotOnHand;

        return [
            'stock_count_id' => StockCount::factory(),
            'product_id' => Product::factory(),
            'snapshot_on_hand' => $snapshotOnHand,
            'snapshot_reserved' => 0,
            'snapshot_version' => 1,
            'snapshot_captured_at' => now(),
            'counted_quantity' => $countedQuantity,
            'difference' => 0,
            'reason_code' => null,
            'notes' => null,
        ];
    }

    public function withDiscrepancy(int $difference, string $reason = StockCountItem::REASON_STOCKTAKE_CORRECTION): static
    {
        return $this->state(function (array $attributes) use ($difference, $reason) {
            $snapshotOnHand = $attributes['snapshot_on_hand'] ?? 10;
            $counted = max(0, $snapshotOnHand + $difference);
            $diff = $counted - $snapshotOnHand;

            return [
                'counted_quantity' => $counted,
                'difference' => $diff,
                'reason_code' => $diff !== 0 ? $reason : null,
                'notes' => $diff !== 0 ? "Variance of {$diff} noted during physical shelf count." : null,
            ];
        });
    }
}
