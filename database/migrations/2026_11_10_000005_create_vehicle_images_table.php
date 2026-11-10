<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Locally stored vehicle photographs, with the credit and licence
 * information needed for attribution.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();

            // Only two kinds of photograph exist, so the database enforces it.
            $table->enum('type', ['exterior', 'interior']);

            $table->string('path');                    // relative to /public
            $table->string('alt');
            $table->string('creator');
            $table->string('source_name');             // "Wikimedia Commons" or "Unsplash"
            $table->string('source_url', 500);
            $table->string('license');
            $table->unsignedSmallInteger('sort_order');
            $table->timestamps();

            $table->index(['vehicle_id', 'type', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_images');
    }
};
