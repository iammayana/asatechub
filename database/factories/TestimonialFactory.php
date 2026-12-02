<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Testimonial;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends Factory<Testimonial>
 */
class TestimonialFactory extends Factory
{
    protected $model = Testimonial::class;

    public function newModel(array $attributes = []): Model
    {
        return (new Testimonial)->forceFill($attributes);
    }

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'display_name' => 'SAMPLE — NOT REAL Customer',
            'organisation' => 'SAMPLE — NOT REAL School Kaduna',
            'product_or_service' => 'Laptops & Repair Support',
            'testimonial_text' => 'SAMPLE — NOT REAL Reliable hardware delivery and ICT servicing.',
            'rating' => 5,
            'has_permission' => true,
            'consent_text_version' => Testimonial::CONSENT_VERSION_V1,
            'consent_text_snapshot' => Testimonial::CONSENT_TEXT_V1,
            'permission_recorded_at' => now(),
            'status' => Testimonial::STATUS_AWAITING_APPROVAL,
            'rejection_reason' => null,
            'reviewed_by' => null,
            'reviewed_at' => null,
            'published_at' => null,
        ];
    }
}
