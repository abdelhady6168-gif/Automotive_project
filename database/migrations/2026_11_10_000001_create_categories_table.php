<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The three collections: Luxury Cars, Sports Cars and Pickup Trucks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();          // used in URLs: /categories/{slug}
            $table->string('name');                    // "Luxury Cars"
            $table->string('headline');                // category page headline
            $table->string('intro');                   // short supporting sentence
            $table->string('chapter_title');           // homepage chapter, e.g. "The art of luxury."
            $table->string('title_style', 20);         // "serif" or "condensed" heading typography
            $table->string('hero_image_path');         // relative to /public
            $table->string('hero_image_alt');
            $table->unsignedSmallInteger('sort_order');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
