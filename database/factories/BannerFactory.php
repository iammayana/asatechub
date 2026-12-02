<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Banner;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;

/**
 * @extends Factory<Banner>
 */
class BannerFactory extends Factory
{
    protected $model = Banner::class;

    public function newModel(array $attributes = []): Model
    {
        return (new Banner)->forceFill($attributes);
    }

    public function definition(): array
    {
        return [
            'headline' => 'SAMPLE — NOT REAL Kaduna Back-to-School ICT Setup',
            'subtext' => 'SAMPLE — NOT REAL Laptops, projectors, and setup support.',
            'button_text' => 'Browse Shop',
            'button_link' => '/shop',
            'image_path' => null,
            'image_alt_text' => '',
            'start_date' => null,
            'expiry_date' => null,
            'is_active' => false,
            'created_by' => User::factory(),
            'activated_by' => null,
            'activated_at' => null,
        ];
    }
}
