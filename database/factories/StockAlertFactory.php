<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Product;
use App\Models\StockAlert;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockAlert>
 */
class StockAlertFactory extends Factory
{
    protected $model = StockAlert::class;

    public function definition(): array
    {
        return [
            'alertable_type' => Product::class,
            'alertable_id' => Product::factory(),
            'kind' => StockAlert::KIND_SHOP_PRODUCT,
            'threshold' => 3,
            'metric_at_breach' => 2,
            'status' => StockAlert::STATUS_NEW,
            'acknowledged_by_staff_id' => null,
            'acknowledged_at' => null,
            'resolved_by_movement_id' => null,
            'resolved_at' => null,
        ];
    }

    public function acknowledged(User $staff = null): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => StockAlert::STATUS_ACKNOWLEDGED,
            'acknowledged_by_staff_id' => $staff?->id ?? User::factory(),
            'acknowledged_at' => now(),
        ]);
    }

    public function resolved(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => StockAlert::STATUS_RESOLVED,
            'resolved_at' => now(),
        ]);
    }
}
