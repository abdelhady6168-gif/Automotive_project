<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\ManufacturerPage;
use Database\Seeders\ManufacturerPageSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The manufacturer_pages table (Stage 5A): Porsche's page content is seeded
 * exactly as in the concept (src/pages/PorschePage.tsx), and the table's
 * constraints keep the one-to-one relationship intact.
 */
class ManufacturerPageContentTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function porsche(): Manufacturer
    {
        return Manufacturer::where('slug', 'porsche')->firstOrFail();
    }

    public function test_only_porsche_has_a_page(): void
    {
        $this->assertSame(1, ManufacturerPage::count());
        $this->assertNotNull($this->porsche()->page);

        $withoutPage = Manufacturer::where('slug', '!=', 'porsche')->get();
        $this->assertCount(10, $withoutPage);
        foreach ($withoutPage as $manufacturer) {
            $this->assertNull($manufacturer->page, $manufacturer->name);
        }
    }

    public function test_porsche_page_text_matches_the_concept(): void
    {
        $page = $this->porsche()->page;

        // Copied from the concept, independently of the seed data file.
        $this->assertSame('One idea, refined relentlessly: make every input immediate and every gram accountable.', $page->tagline);
        $this->assertSame(['Engineering as', 'identity.'], [$page->origin_title, $page->origin_title_emphasis]);
        $this->assertSame('Porsche was conceived first as an engineering office, not an image. That origin still defines the marque.', $page->origin_lead);
        $this->assertSame('From the compact 356 to the enduring rear-engine 911 and the high-voltage Taycan, each generation asks the same question: how can performance become more precise, more repeatable and more human?', $page->origin_body);
        $this->assertSame(['Six moments', 'An unbroken', 'line.'], [$page->timeline_eyebrow, $page->timeline_title, $page->timeline_title_emphasis]);
        $this->assertSame("Evolution,\nnot fashion.", $page->design_title);
        $this->assertSame('Porsche design is a discipline of continuity. Proportion, surface and identity evolve only when a functional reason makes change inevitable.', $page->design_text);
        $this->assertSame("Response,\nrepeated.", $page->engineering_title);
        $this->assertSame('Performance is meaningful when it remains available: lap after lap, stop after stop, input after input.', $page->engineering_text);
        $this->assertSame(['Three forms of', 'performance.'], [$page->collection_title, $page->collection_title_emphasis]);
        $this->assertSame('Return to luxury collection', $page->return_link_text);
    }

    public function test_porsche_page_uses_the_concept_photographs(): void
    {
        $page = $this->porsche()->page;

        $this->assertSame(
            [
                ['images/backgrounds/porsche-track.jpg', 'Porsche driving on a race circuit at night'],
                ['images/backgrounds/porsche-dark.jpg', 'Porsche in a dark studio'],
                ['images/backgrounds/detail.jpg', 'Automotive lighting and material detail'],
            ],
            [
                [$page->hero_image_path, $page->hero_image_alt],
                [$page->gallery_image_path, $page->gallery_image_alt],
                [$page->detail_image_path, $page->detail_image_alt],
            ],
        );

        foreach ([$page->hero_image_path, $page->gallery_image_path, $page->detail_image_path] as $path) {
            $this->assertFileExists(public_path($path));
        }
    }

    public function test_relationships_work_in_both_directions(): void
    {
        $page = $this->porsche()->page;

        $this->assertTrue($page->manufacturer->is($this->porsche()));
        $this->assertSame('luxury', $page->returnCategory->slug);
    }

    public function test_the_page_facts_and_milestones_stay_in_their_existing_tables(): void
    {
        $porsche = $this->porsche();

        $this->assertSame([1931, 'Ferdinand Porsche', 'Stuttgart, Germany'], [$porsche->founded_year, $porsche->founder, $porsche->home_city]);
        $this->assertSame([1931, 1948, 1963, 1970, 2002, 2019], $porsche->milestones->pluck('year')->all());
    }

    public function test_a_manufacturer_cannot_have_two_pages(): void
    {
        $this->expectException(QueryException::class);

        ManufacturerPage::create(['manufacturer_id' => $this->porsche()->id] + $this->porsche()->page->only((new ManufacturerPage)->getFillable()));
    }

    public function test_deleting_a_manufacturer_deletes_its_page(): void
    {
        // Stage 1 forbids deleting a manufacturer that still has vehicles
        // (restrictOnDelete), so its vehicles go first.
        $this->porsche()->vehicles()->delete();
        $this->porsche()->delete();

        $this->assertSame(0, ManufacturerPage::count());
    }

    public function test_deleting_the_return_category_keeps_the_page(): void
    {
        Category::where('slug', 'luxury')->first()->vehicles()->delete(); // vehicles reference the category
        Category::where('slug', 'luxury')->delete();

        $page = $this->porsche()->page;
        $this->assertNotNull($page);
        $this->assertNull($page->return_category_id);
    }

    public function test_running_the_seeder_again_does_not_duplicate_pages(): void
    {
        $this->seed(ManufacturerPageSeeder::class);
        $this->seed(ManufacturerPageSeeder::class);

        $this->assertSame(1, ManufacturerPage::count());
    }
}
