<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\StockCount;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockCount>
 */
class StockCountFactory extends Factory
{
    protected $model = StockCount::class;

    public function definition(): array
    {
        return [
            'count_reference' => 'STK-' . date('Y') . '-' . str_pad((string) fake()->unique()->numberBetween(1, 9999), 4, '0', STR_PAD_LEFT),
            'status' => StockCount::STATUS_DRAFT,
            'created_by_staff_id' => User::factory(),
            'submitted_at' => null,
            'reviewed_by_staff_id' => null,
            'reviewed_at' => null,
            'review_notes' => null,
        ];
    }

    public function submitted(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => StockCount::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ]);
    }

    public function approved(User $approver = null): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => StockCount::STATUS_APPROVED,
            'submitted_at' => now()->subMinutes(30),
            'reviewed_by_staff_id' => $approver?->id ?? User::factory(),
            'reviewed_at' => now(),
            'review_notes' => 'Variance verified and physical adjustment approved.',
        ]);
    }

    public function rejected(User $reviewer = null): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => StockCount::STATUS_REJECTED,
            'submitted_at' => now()->subMinutes(30),
            'reviewed_by_staff_id' => $reviewer?->id ?? User::factory(),
            'reviewed_at' => now(),
            'review_notes' => 'Recount required due to counting discrepancy.',
        ]);
    }
}
