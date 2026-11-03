<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Product;
use App\Models\StockIn;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockIn>
 */
class StockInFactory extends Factory
{
    protected $model = StockIn::class;

    public function definition(): array
    {
        return [
            'reference' => 'REC-' . date('Y') . '-' . str_pad((string) fake()->unique()->numberBetween(1, 9999), 4, '0', STR_PAD_LEFT),
            'product_id' => Product::factory(),
            'quantity_received' => fake()->numberBetween(1, 20),
            'supplier_cost_kobo' => fake()->numberBetween(10000000, 50000000), // ₦100,000 to ₦500,000
            'supplier_name' => fake()->company(),
            'delivery_reference' => 'DN-' . fake()->numerify('#####'),
            'status' => StockIn::STATUS_PENDING,
            'created_by_staff_id' => User::factory(),
            'approved_by_staff_id' => null,
            'approved_at' => null,
            'notes' => 'Supplier delivery received at Kaduna warehouse.',
        ];
    }

    public function approved(User $approver = null): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => StockIn::STATUS_APPROVED,
            'approved_by_staff_id' => $approver?->id ?? User::factory(),
            'approved_at' => now(),
            'notes' => 'Delivery inspected, supplier invoice verified, and physical stock credited.',
        ]);
    }

    public function rejected(User $reviewer = null): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => StockIn::STATUS_REJECTED,
            'approved_by_staff_id' => $reviewer?->id ?? User::factory(),
            'approved_at' => now(),
            'notes' => 'Delivery rejected: items damaged or non-conforming to order spec.',
        ]);
    }
}
