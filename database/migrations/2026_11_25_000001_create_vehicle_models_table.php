<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every 3D model FILE known to the Admin Panel, one row per file.
 *
 *   kind = original   a registered file (already in public/models) or an upload
 *   kind = optimized  a copy made by the optimisation pipeline; parent_id
 *                     points to the original it was made from
 *
 * The original is never changed or replaced: optimisation always writes a
 * new file and a new row. Which model is live on the website is stored in
 * vehicle_3d_settings.published_model_id, not here.
 *
 * Validation results are real columns (counts, versions, extensions) so they
 * can be shown, filtered and counted; only the validator's message list is
 * stored as JSON.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_models', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            // An optimised copy belongs to its original; deleting the original
            // removes its copies too (the files are deleted by the application).
            $table->foreignId('parent_id')->nullable()->constrained('vehicle_models')->cascadeOnDelete();

            $table->string('kind', 10);                  // original | optimized
            $table->string('source', 20);                // registered | uploaded | optimization
            $table->string('path')->unique();            // relative to /public; one row per file
            $table->string('original_filename');
            $table->unsignedBigInteger('size_bytes');
            $table->char('sha256', 64);

            // awaiting_approval | approved | rejected | invalid
            $table->string('status', 20)->default('awaiting_approval')->index();

            // Validation (App\Services\Models\ModelInspector)
            $table->timestamp('validated_at')->nullable();
            $table->string('gltf_version', 10)->nullable();
            $table->string('validator_version', 30)->nullable();
            $table->unsignedInteger('validator_errors')->default(0);
            $table->unsignedInteger('validator_warnings')->default(0);
            $table->unsignedInteger('scene_count')->default(0);
            $table->unsignedInteger('node_count')->default(0);
            $table->unsignedInteger('mesh_count')->default(0);
            $table->unsignedInteger('material_count')->default(0);
            $table->unsignedInteger('texture_count')->default(0);
            $table->unsignedInteger('max_texture_size')->default(0);
            $table->unsignedInteger('triangle_count')->default(0);
            $table->unsignedInteger('vertex_count')->default(0);
            $table->string('extensions_used', 1000)->default('');
            $table->string('extensions_required', 500)->default('');
            $table->json('validation_messages')->nullable(); // first validator errors/warnings
            $table->text('validation_error')->nullable();    // why the model is invalid, in plain words

            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamps();

            $table->index(['vehicle_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_models');
    }
};
