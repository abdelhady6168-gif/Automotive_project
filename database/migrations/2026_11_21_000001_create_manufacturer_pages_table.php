<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The editorial content of a manufacturer's page (/manufacturers/{slug}).
 *
 * One row per manufacturer that has a page (one-to-one with manufacturers).
 * The facts (founded, founder, home) and the milestones already live in the
 * manufacturers and manufacturer_milestones tables; this table holds the
 * page's texts and photographs, so a future Admin Panel can edit them.
 *
 * Titles with an italic red ending are split in two columns, e.g.
 * origin_title = "Engineering as", origin_title_emphasis = "identity."
 * A line break inside a title (design_title "Evolution,\nnot fashion.")
 * is stored as a newline character.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manufacturer_pages', function (Blueprint $table) {
            $table->id();
            // unique(): a manufacturer has at most one page. Deleting the manufacturer deletes its page.
            $table->foreignId('manufacturer_id')->unique()->constrained()->cascadeOnDelete();

            // 1. Hero
            $table->string('hero_image_path');
            $table->string('hero_image_alt');
            $table->text('tagline');

            // 2. Origin
            $table->string('origin_title');
            $table->string('origin_title_emphasis');
            $table->text('origin_lead');
            $table->text('origin_body');

            // 3. Timeline (the milestones themselves are in manufacturer_milestones)
            $table->string('timeline_eyebrow');
            $table->string('timeline_title');
            $table->string('timeline_title_emphasis');

            // 4. Philosophy panels and photographs
            $table->string('design_title');
            $table->text('design_text');
            $table->string('engineering_title');
            $table->text('engineering_text');
            $table->string('gallery_image_path');
            $table->string('gallery_image_alt');
            $table->string('detail_image_path');
            $table->string('detail_image_alt');

            // 5. Collection (the vehicles come from the vehicles table)
            $table->string('collection_title');
            $table->string('collection_title_emphasis');
            // The collection the "Return to …" link leads to. If that category is
            // deleted, the link is simply left out (nullOnDelete), not the page.
            $table->foreignId('return_category_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('return_link_text')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manufacturer_pages');
    }
};
