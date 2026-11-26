<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Per-vehicle 3D settings (moved from config/vehicle_3d.php in Stage 7D):
 *
 *   preset + overrides   the shared studio's framing. An empty (null)
 *                        override means "use the preset's value".
 *   published_model_id   the model shown on the website (null = none yet:
 *                        the studio shows "3D model reserved", the Jesko
 *                        uses its configured fallback file)
 *   previous_model_id    the model published before it, for rollback
 *
 * The existing 32 framing entries are copied here exactly (preset only: no
 * vehicle had overrides or an enabled model). On a fresh install the
 * vehicles do not exist yet when migrations run; Vehicle3DSettingsSeeder
 * fills the table from the same data file after the vehicles are seeded.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_3d_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->unique()->constrained()->cascadeOnDelete();

            $table->string('preset', 20);
            $table->decimal('scale', 8, 3)->nullable();
            $table->decimal('position_x', 8, 3)->nullable();
            $table->decimal('position_y', 8, 3)->nullable();
            $table->decimal('position_z', 8, 3)->nullable();
            $table->decimal('rotation_x', 7, 2)->nullable();   // degrees
            $table->decimal('rotation_y', 7, 2)->nullable();
            $table->decimal('rotation_z', 7, 2)->nullable();
            $table->decimal('camera_distance', 6, 2)->nullable();
            $table->decimal('camera_height', 6, 2)->nullable();
            $table->decimal('target_height', 6, 2)->nullable();
            $table->decimal('field_of_view', 5, 1)->nullable();

            // nullOnDelete: deleting a model row never leaves a dangling id; the
            // application additionally refuses to delete a published model.
            $table->foreignId('published_model_id')->nullable()->constrained('vehicle_models')->nullOnDelete();
            $table->foreignId('previous_model_id')->nullable()->constrained('vehicle_models')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        // Copy the existing framing for the vehicles that already exist.
        $presets = require database_path('seeders/data/vehicle_3d_settings.php');
        $vehicleIds = DB::table('vehicles')->whereIn('slug', array_keys($presets))->pluck('id', 'slug');
        foreach ($vehicleIds as $slug => $vehicleId) {
            DB::table('vehicle_3d_settings')->insert([
                'vehicle_id' => $vehicleId,
                'preset' => $presets[$slug],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_3d_settings');
    }
};
