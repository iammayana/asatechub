<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ContentImage;
use App\Models\ContentPage;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * @extends Factory<ContentImage>
 */
class ContentImageFactory extends Factory
{
    protected $model = ContentImage::class;

    public function newModel(array $attributes = []): Model
    {
        return (new ContentImage)->forceFill($attributes);
    }

    public function definition(): array
    {
        return [
            'content_page_id' => ContentPage::factory(),
            'image_path' => 'content/sample/'.Str::random(12).'.jpg',
            'alt_text' => 'SAMPLE — NOT REAL ICT showcase image',
            'display_order' => 1,
        ];
    }
}
