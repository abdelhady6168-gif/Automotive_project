<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historical milestones shown on a manufacturer page (e.g. Porsche's six moments).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manufacturer_milestones', function (Blueprint $table) {
            $table->id();
            // Deleting a manufacturer also deletes its milestones.
            $table->foreignId('manufacturer_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->string('title');
            $table->text('description');
            $table->unsignedSmallInteger('sort_order');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manufacturer_milestones');
    }
};
