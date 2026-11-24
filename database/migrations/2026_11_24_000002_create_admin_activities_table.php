<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Admin Panel's activity log ("Recent activity" on the dashboard).
 *
 * Rows are written by App\Services\ActivityLog, never edited afterwards, so
 * there is only created_at (no updated_at).
 *
 * subject_label keeps a copy of the item's name at the time of the action,
 * so "Deleted vehicle DB12" stays readable after the vehicle is gone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_activities', function (Blueprint $table) {
            $table->id();
            // Who did it. If that user is ever deleted, the entry stays (user_id becomes null).
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 40);                    // "signed in", later "created", "updated", "deleted"…
            $table->string('subject_type', 40)->nullable();  // "vehicle", "manufacturer"…
            $table->string('subject_label')->nullable();     // "Aston Martin DB12"
            $table->string('subject_url', 500)->nullable();  // link to the item, while it exists
            $table->timestamp('created_at')->useCurrent()->index(); // newest first on the dashboard
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_activities');
    }
};
