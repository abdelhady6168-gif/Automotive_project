<?php

namespace Database\Seeders;

use App\Models\Vehicle;
use App\Models\Vehicle3DSetting;
use Illuminate\Database\Seeder;

/**
 * The framing preset of each vehicle's shared 3D studio, from
 * database/seeders/data/vehicle_3d_settings.php (fresh installs and tests;
 * existing databases got the same rows from the 2026_11_25 migration).
 *
 * Only the preset is written: existing overrides and published models are
 * never touched, so running it again does not undo Admin Panel changes.
 */
class Vehicle3DSettingsSeeder extends Seeder
{
    public function run(): void
    {
        $presets = require database_path('seeders/data/vehicle_3d_settings.php');

        foreach (Vehicle::whereIn('slug', array_keys($presets))->get() as $vehicle) {
            Vehicle3DSetting::firstOrCreate(['vehicle_id' => $vehicle->id], ['preset' => $presets[$vehicle->slug]]);
        }
    }
}
