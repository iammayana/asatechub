<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ContentPage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * @extends Factory<ContentPage>
 */
class ContentPageFactory extends Factory
{
    protected $model = ContentPage::class;

    public function newModel(array $attributes = []): Model
    {
        return (new ContentPage)->forceFill($attributes);
    }

    public function definition(): array
    {
        $title = 'SAMPLE — NOT REAL '.fake()->words(3, true);

        return [
            'type' => ContentPage::TYPE_ABOUT_SECTION,
            'title' => $title,
            'slug' => Str::slug($title).'-'.Str::lower(Str::random(5)),
            'body' => 'SAMPLE — NOT REAL ASATECHUB Kaduna editorial content body for testing.',
            'meta_description' => 'SAMPLE — NOT REAL ICT content summary.',
            'sort_order' => 0,
            'status' => ContentPage::STATUS_DRAFT,
            'rejection_reason' => null,
            'created_by' => User::factory(),
            'approved_by' => null,
            'published_at' => null,
        ];
    }

    public function published(?User $owner = null): static
    {
        return $this->state(fn () => [
            'status' => ContentPage::STATUS_PUBLISHED,
            'approved_by' => $owner?->id ?? User::factory(),
            'published_at' => now(),
        ]);
    }
}
