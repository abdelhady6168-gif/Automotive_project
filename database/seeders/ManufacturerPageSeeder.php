<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Manufacturer;
use Illuminate\Database\Seeder;

/**
 * Seeds the manufacturer pages (currently Porsche only) from
 * database/seeders/data/manufacturer_pages.php.
 * Runs after CategorySeeder and ManufacturerSeeder, whose rows it refers to.
 */
class ManufacturerPageSeeder extends Seeder
{
    public function run(): void
    {
        $pages = require database_path('seeders/data/manufacturer_pages.php');

        foreach ($pages as $manufacturerSlug => $data) {
            $manufacturer = Manufacturer::where('slug', $manufacturerSlug)->firstOrFail();

            // The data file names the return collection by slug; the table stores its id.
            $data['return_category_id'] = Category::where('slug', $data['return_category'])->firstOrFail()->id;
            unset($data['return_category']);

            // updateOrCreate through the relationship: creates the page the first
            // time and updates it on later runs, so re-seeding never duplicates it.
            $manufacturer->page()->updateOrCreate([], $data);
        }
    }
}
