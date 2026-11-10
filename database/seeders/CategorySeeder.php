<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = require database_path('seeders/data/categories.php');

        foreach ($categories as $category) {
            // Match on slug, so re-running the seeder updates rather than duplicates.
            Category::updateOrCreate(['slug' => $category['slug']], $category);
        }
    }
}
