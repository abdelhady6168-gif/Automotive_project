<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The eleven manufacturers. Only those with has_page = true get their own
 * page (currently Porsche); the rest are shown as "Archive expansion".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manufacturers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('slug')->unique();
            $table->unsignedSmallInteger('sort_order');
            $table->boolean('has_page')->default(false);

            // Identity facts — only filled in for manufacturers that have a page.
            $table->unsignedSmallInteger('founded_year')->nullable();
            $table->string('founder')->nullable();
            $table->string('home_city')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manufacturers');
    }
};
