<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Faq;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends Factory<Faq>
 */
class FaqFactory extends Factory
{
    protected $model = Faq::class;

    public function newModel(array $attributes = []): Model
    {
        return (new Faq)->forceFill($attributes);
    }

    public function definition(): array
    {
        return [
            'question' => 'SAMPLE — NOT REAL How are orders paid?',
            'answer' => 'SAMPLE — NOT REAL Orders are paid via manual bank transfer verification.',
            'category' => Faq::CATEGORY_PAYMENTS,
            'sort_order' => 0,
            'status' => Faq::STATUS_DRAFT,
            'rejection_reason' => null,
            'created_by' => User::factory(),
            'approved_by' => null,
            'published_at' => null,
        ];
    }
}
