<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $order = 1;
        foreach (Category::SIX_TAXONOMY_CATEGORIES as $name => $description) {
            $slug = Str::slug($name);
            Category::updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'description' => $description,
                    'display_order' => $order++,
                    'is_active' => true,
                ]
            );
        }

        // Clean up any legacy or mismatched names if present
        Category::where('slug', 'desktop-computers')->delete();
    }
}
