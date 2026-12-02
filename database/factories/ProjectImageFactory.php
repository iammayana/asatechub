<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Project;
use App\Models\ProjectImage;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * @extends Factory<ProjectImage>
 */
class ProjectImageFactory extends Factory
{
    protected $model = ProjectImage::class;

    public function newModel(array $attributes = []): Model
    {
        return (new ProjectImage)->forceFill($attributes);
    }

    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'image_path' => 'projects/sample/'.Str::random(12).'.png',
            'alt_text' => 'SAMPLE — NOT REAL project installation photo',
            'display_order' => 1,
            'is_primary' => false,
        ];
    }
}
