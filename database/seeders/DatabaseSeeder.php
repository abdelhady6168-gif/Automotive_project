<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the exhibition content. The order matters: vehicles reference
     * categories and manufacturers, so those must exist first.
     */
    public function run(): void
    {
        $this->call([
            CategorySeeder::class,
            ManufacturerSeeder::class,
            ManufacturerPageSeeder::class, // needs manufacturers and categories
            VehicleSeeder::class,
            VehicleExperienceSeeder::class, // needs vehicles
            Vehicle3DSettingsSeeder::class, // needs vehicles: studio framing presets
            AdminUserSeeder::class,         // the main administrator, from .env (ADMIN_*)
        ]);
    }
}
