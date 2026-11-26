<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The optimisation history: one row per optimisation request, from
 * "queued" to "succeeded" or "failed". A succeeded run points to the
 * optimised model it produced (result_model_id).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('model_optimizations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('source_model_id')->constrained('vehicle_models')->cascadeOnDelete();
            $table->foreignId('result_model_id')->nullable()->constrained('vehicle_models')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // null for automatic runs

            $table->string('trigger', 10);          // automatic | manual
            $table->string('profile', 20);          // performance | balanced | high_quality | custom
            $table->unsignedSmallInteger('texture_size');
            $table->unsignedTinyInteger('geometry_percent');
            $table->string('compression', 10);      // none | meshopt | draco

            $table->string('status', 10)->default('queued')->index(); // queued | running | succeeded | failed
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();

            // What actually happened (reported by scripts/gltf/optimize.mjs, then verified).
            $table->unsignedBigInteger('size_before')->nullable();
            $table->unsignedBigInteger('size_after')->nullable();
            $table->unsignedInteger('triangles_before')->nullable();
            $table->unsignedInteger('triangles_after')->nullable();
            $table->unsignedSmallInteger('textures_resized')->nullable();
            $table->json('steps')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('model_optimizations');
    }
};
