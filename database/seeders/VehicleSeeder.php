<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\Vehicle;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Seeds the 33 vehicles and their photographs.
 * Must run after CategorySeeder and ManufacturerSeeder.
 */
class VehicleSeeder extends Seeder
{
    public function run(): void
    {
        $vehicles = require database_path('seeders/data/vehicles.php');

        // Look-up tables: "Aston Martin" => 1, "luxury" => 1, ...
        $manufacturerIds = Manufacturer::pluck('id', 'name');
        $categoryIds = Category::pluck('id', 'slug');

        foreach ($vehicles as $data) {
            $images = $data['images'];
            $manufacturerName = $data['manufacturer'];
            $categorySlug = $data['category'];
            unset($data['images'], $data['manufacturer'], $data['category']);

            // Fail loudly on a typo in the data file instead of silently skipping a vehicle.
            if (! isset($manufacturerIds[$manufacturerName], $categoryIds[$categorySlug])) {
                throw new RuntimeException("Unknown manufacturer or category for vehicle [{$data['slug']}].");
            }

            // manufacturer_id and category_id are deliberately not in Vehicle::$fillable,
            // so they are set explicitly here rather than through mass assignment.
            $vehicle = Vehicle::firstOrNew(['slug' => $data['slug']]);
            $vehicle->fill($data);
            $vehicle->manufacturer_id = $manufacturerIds[$manufacturerName];
            $vehicle->category_id = $categoryIds[$categorySlug];
            $vehicle->save();

            $vehicle->images()->delete();
            $vehicle->images()->createMany($images);
        }
    }
}
