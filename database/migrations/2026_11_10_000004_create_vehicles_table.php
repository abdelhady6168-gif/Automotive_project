<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The 33 vehicles. Display values (power, acceleration, top speed) are stored
 * exactly as written in the concept, e.g. "1,600 HP" or "—".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();

            // restrictOnDelete: a manufacturer/category cannot be deleted while
            // vehicles still belong to it, so no vehicle is ever left orphaned.
            $table->foreignId('manufacturer_id')->constrained()->restrictOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();

            $table->string('slug')->unique();          // used in URLs: /vehicles/{slug}
            $table->string('model');
            $table->string('descriptor');              // one-line summary on cards

            // Headline figures, as displayed.
            $table->string('power');
            $table->unsignedInteger('power_hp');       // numeric copy of "power", used for sorting
            $table->string('acceleration');            // 0–60 mph
            $table->string('top_speed');

            // Editorial content for the vehicle page.
            $table->string('generation');
            $table->string('headline');
            $table->string('tone', 20);                // luxury | precision | hypercar | muscle | track | utility
            $table->string('powertrain');
            $table->string('torque');
            $table->string('transmission');
            $table->string('drivetrain');
            $table->text('design_text');
            $table->text('engineering_text');
            $table->string('interior_title');
            $table->text('interior_text');

            $table->unsignedSmallInteger('sort_order')->index(); // curated collection order
            $table->boolean('has_3d_experience')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicles');
    }
};
