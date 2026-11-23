<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The editorial content of a dedicated vehicle experience page
 * (currently the Koenigsegg Jesko, /vehicles/koenigsegg-jesko).
 *
 * One row per vehicle that has an experience (one-to-one with vehicles).
 * The vehicle's own data (model, power, photographs…) stays in the vehicles
 * and vehicle_images tables. The 3D model file and its rendering settings are
 * NOT stored here: they live in config/vehicle_3d.php.
 *
 * Four columns hold lists as JSON. Their shape is documented and validated in
 * App\Models\VehicleExperience::rules():
 *   hero_facts       [{label, value}] × 3   the facts beside the tagline
 *   specifications   [{label, value}] × 1–9 "Numbers with purpose."
 *   scenes           [{title, copy, stat}] × 8, one per scroll scene
 *   related          [{slug, text}]           related vehicles with their editorial text
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_experiences', function (Blueprint $table) {
            $table->id();
            // unique(): a vehicle has at most one experience. Deleting the vehicle deletes it.
            $table->foreignId('vehicle_id')->unique()->constrained()->cascadeOnDelete();

            // Hero
            $table->text('tagline');
            $table->json('hero_facts');
            $table->text('authenticity_disclosure');

            // The eight captions of the scroll-controlled 3D studio
            $table->json('scenes');

            // 09 / The brief
            $table->string('brief_title');
            $table->string('brief_title_emphasis');
            $table->text('brief_lead');
            $table->text('brief_body');

            // 10 / Technical record
            $table->json('specifications');

            // Related vehicles and the closing link (the collection is the vehicle's category)
            $table->json('related');
            $table->string('return_link_text');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_experiences');
    }
};
