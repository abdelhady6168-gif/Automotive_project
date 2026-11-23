<?php

namespace Database\Seeders;

use App\Models\Vehicle;
use App\Models\VehicleExperience;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;

/**
 * Seeds the dedicated vehicle experience pages (currently the Jesko) from
 * database/seeders/data/vehicle_experiences.php.
 * Runs after VehicleSeeder: it refers to vehicles (its own and the related ones).
 */
class VehicleExperienceSeeder extends Seeder
{
    public function run(): void
    {
        $experiences = require database_path('seeders/data/vehicle_experiences.php');

        foreach ($experiences as $vehicleSlug => $data) {
            $vehicle = Vehicle::where('slug', $vehicleSlug)->firstOrFail();

            // Check the content (including every JSON list) before saving it.
            // validate() throws an exception that names the wrong field.
            Validator::make($data, VehicleExperience::rules())->validate();

            // Creates the row the first time and updates it on later runs.
            $vehicle->experience()->updateOrCreate([], $data);
        }
    }
}
