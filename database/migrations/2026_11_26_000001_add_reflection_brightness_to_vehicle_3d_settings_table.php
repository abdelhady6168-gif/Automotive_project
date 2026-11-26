<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Public studio lighting per vehicle (Admin Panel → 3D models → Advanced
 * settings → Public studio lighting).
 *
 * reflection_brightness multiplies the strength of the vehicle's studio
 * reflections (0.42 rising to 0.50 while scrolling). NULL means "default"
 * (1.00×), so every existing vehicle keeps exactly its current lighting.
 * Allowed values: 0.25–2.50 (validated in the Admin Panel).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicle_3d_settings', function (Blueprint $table) {
            $table->decimal('reflection_brightness', 4, 2)->nullable()->after('field_of_view');
        });
    }

    public function down(): void
    {
        Schema::table('vehicle_3d_settings', function (Blueprint $table) {
            $table->dropColumn('reflection_brightness');
        });
    }
};
