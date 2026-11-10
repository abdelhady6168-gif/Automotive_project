<?php

namespace Database\Seeders;

use App\Models\Manufacturer;
use Illuminate\Database\Seeder;

class ManufacturerSeeder extends Seeder
{
    public function run(): void
    {
        $manufacturers = require database_path('seeders/data/manufacturers.php');

        foreach ($manufacturers as $data) {
            // Milestones live in their own table, so split them off first.
            $milestones = $data['milestones'];
            unset($data['milestones']);

            $manufacturer = Manufacturer::updateOrCreate(['slug' => $data['slug']], $data);

            // Replace the milestones so the database always mirrors the data file.
            $manufacturer->milestones()->delete();
            $manufacturer->milestones()->createMany($milestones);
        }
    }
}
