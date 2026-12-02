<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    protected $model = Project::class;

    public function newModel(array $attributes = []): Model
    {
        return (new Project)->forceFill($attributes);
    }

    public function definition(): array
    {
        $title = 'SAMPLE — NOT REAL Deployment '.fake()->words(2, true);

        return [
            'title' => $title,
            'slug' => Str::slug($title).'-'.Str::lower(Str::random(5)),
            'description' => 'SAMPLE — NOT REAL Kaduna campus ICT infrastructure deployment.',
            'client_type' => 'School',
            'scope_summary' => 'SAMPLE — NOT REAL Projector & laptop setup.',
            'products_services_used' => 'Laptops, Projectors, Installation',
            'outcome' => 'SAMPLE — NOT REAL Operational classroom lab.',
            'sort_order' => 0,
            'status' => Project::STATUS_DRAFT,
            'rejection_reason' => null,
            'created_by' => User::factory(),
            'approved_by' => null,
            'published_at' => null,
        ];
    }

    public function published(?User $owner = null): static
    {
        return $this->state(fn () => [
            'status' => Project::STATUS_PUBLISHED,
            'approved_by' => $owner?->id ?? User::factory(),
            'published_at' => now(),
        ]);
    }
}
