<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The homepage reproduces the concept's seven sections (src/pages/HomePage.tsx),
 * with categories, manufacturers and counts read from the database.
 */
class HomePageTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_the_seven_sections_appear_in_the_concept_order(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSeeInOrder([
                'Digital automotive exhibition', 'Engineered to', 'Inspire.',   // 1. hero
                'The collection', 'More than machines. A reflection of',       // 2. introduction
                'Material / Light / Form',
                'Three disciplines', 'Curated by',                              // 3. collections
                'Eleven manufacturers', 'Ideas with a',                         // 4. manufacturers
                'Featured experience / 01', 'Beyond', 'the limit.',             // 5. featured
                'Purpose / Appreciation', 'A record of',                        // 6. about
                'Closing statement', 'Excellence is', 'never accidental.',      // 7. closing
            ]);
    }

    public function test_anchor_targets_exist_for_scroll_and_about_links(): void
    {
        $this->get(route('home'))
            ->assertSee('href="#introduction"', false)
            ->assertSee('id="introduction"', false)
            ->assertSee('id="about"', false);
    }

    public function test_introduction_counts_come_from_the_database(): void
    {
        $this->get(route('home'))
            ->assertSee('This exhibition brings together 33 vehicles from 11');

        // Removing a vehicle changes the sentence, proving the number is not hard-coded.
        Vehicle::where('slug', 'toyota-hilux-gr-sport')->delete();

        $this->get(route('home'))
            ->assertSee('This exhibition brings together 32 vehicles from 11');
    }

    public function test_collection_cards_follow_the_categories_table(): void
    {
        $response = $this->get(route('home'));

        // "0<!-- -->1<!-- --> / Collection" is how "01 / Collection" appears in the HTML
        // (the markers are invisible; see pages/home/collections.blade.php).
        $response->assertSeeInOrder([
            '0<!-- -->1<!-- --> / Collection', 'Luxury Cars', 'The art of luxury.',
            '0<!-- -->2<!-- --> / Collection', 'Sports Cars', 'Built to perform.',
            '0<!-- -->3<!-- --> / Collection', 'Pickup Trucks', 'Engineered for more.',
        ], false);

        foreach (Category::all() as $category) {
            $response->assertSee('href="'.route('categories.show', $category).'"', false)
                ->assertSee('src="'.asset($category->hero_image_path).'"', false)
                ->assertSee('alt="'.$category->hero_image_alt.'"', false);
        }
    }

    public function test_only_the_luxury_card_title_uses_the_serif_typeface(): void
    {
        $this->get(route('home'))
            ->assertSee('md:text-8xl font-serif">The art of luxury.', false)
            ->assertSee('md:text-8xl font-display font-semibold">Built to perform.', false)
            ->assertSee('md:text-8xl font-display font-semibold">Engineered for more.', false);
    }

    public function test_manufacturers_are_listed_in_curated_order_with_only_porsche_linked(): void
    {
        $response = $this->get(route('home'));

        $names = Manufacturer::orderBy('sort_order')->pluck('name')->all();
        $response->assertSeeInOrder($names);

        $response->assertSee('href="'.route('manufacturers.show', 'porsche').'"', false)
            ->assertDontSee('href="'.route('manufacturers.show', 'bentley').'"', false);

        // Every manufacturer without a page shows the "Archive expansion" label.
        // (Matched with its classes, because the shared compare panel uses the same words.)
        $withoutPage = Manufacturer::where('has_page', false)->count();
        $label = '<span class="tech-label hidden sm:block">Archive expansion</span>';
        $this->assertSame($withoutPage, substr_count($response->getContent(), $label));
    }

    public function test_featured_experience_links_to_the_jesko_study(): void
    {
        $this->get(route('home'))
            ->assertSee('href="'.route('vehicles.show', 'koenigsegg-jesko').'"', false)
            ->assertSee('Enter the experience');
    }

    public function test_concept_photography_is_used(): void
    {
        $response = $this->get(route('home'));

        foreach (['images/backgrounds/porsche-dark.jpg', 'images/backgrounds/detail.jpg',
            'images/backgrounds/porsche-track.jpg', 'images/categories/luxury-studio.jpg'] as $path) {
            $response->assertSee('src="'.asset($path).'"', false);
            $this->assertFileExists(public_path($path));
        }
    }
}
