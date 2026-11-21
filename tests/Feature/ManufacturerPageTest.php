<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Manufacturer pages, /manufacturers/{slug} (concept: src/pages/PorschePage.tsx).
 * One reusable page; all content from the database.
 */
class ManufacturerPageTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    /** The vehicle cards on a page, as slugs in the order they appear (footer links ignored). */
    private function vehicleLinksOn(string $html): array
    {
        preg_match_all('#href="'.preg_quote(url('/vehicles'), '#').'/([a-z0-9-]+)">\s*<article#', $html, $matches);

        return $matches[1];
    }

    private function porschePage(): string
    {
        return $this->get(route('manufacturers.show', 'porsche'))->assertOk()->getContent();
    }

    public function test_the_porsche_page_loads(): void
    {
        $this->get('/manufacturers/porsche')->assertOk();
    }

    public function test_the_hero_shows_the_manufacturer_information_from_the_database(): void
    {
        $this->get(route('manufacturers.show', 'porsche'))
            ->assertSee('Manufacturer / 02')
            ->assertSee('uppercase leading-[.68] tracking-[-.055em]">Porsche</h1>', false)
            ->assertSee('One idea, refined relentlessly: make every input immediate and every gram accountable.')
            ->assertSeeInOrder(['Founded', '1931', 'Founder', 'Ferdinand Porsche', 'Home', 'Stuttgart, Germany'])
            ->assertSee('src="'.asset('images/backgrounds/porsche-track.jpg').'"', false)
            ->assertSee('alt="Porsche driving on a race circuit at night"', false);
    }

    public function test_the_five_sections_appear_in_the_concept_order(): void
    {
        $this->get(route('manufacturers.show', 'porsche'))
            ->assertSeeInOrder([
                'Manufacturer / 02',                                         // 1. hero
                'Origin', 'Engineering as', 'identity.',                     // 2. origin
                'Porsche was conceived first as an engineering office',
                'From the compact 356',
                'Six moments', 'An unbroken', 'line.',                       // 3. timeline
                'Design philosophy', 'Evolution,<br />', 'not fashion.',      // 4. philosophy
                'Engineering philosophy', 'Response,<br />', 'repeated.',
                'Porsche in a dark studio', 'Automotive lighting and material detail',
                'The collection', 'Three forms of', 'performance.',          // 5. collection
                'Return to luxury collection',
            ], false);
    }

    public function test_the_six_milestones_appear_in_order_with_their_numbers(): void
    {
        $this->get(route('manufacturers.show', 'porsche'))
            ->assertSeeInOrder([
                '0<!-- -->1', '1931', 'Engineering begins', 'Ferdinand Porsche establishes his independent engineering office in Stuttgart.',
                '0<!-- -->2', '1948', 'The first Porsche', 'The 356 No. 1 receives its road permit',
                '0<!-- -->3', '1963', 'An icon takes form', 'The original 911 is presented in Frankfurt',
                '0<!-- -->4', '1970', 'Le Mans victory', 'The 917 delivers Porsche its first overall win',
                '0<!-- -->5', '2002', 'A new dimension', 'The Cayenne broadens the marque',
                '0<!-- -->6', '2019', 'Electric performance', 'The Taycan translates Porsche response',
            ], false);
    }

    public function test_the_collection_shows_porsches_vehicles_in_curated_order(): void
    {
        $expected = Vehicle::whereRelation('manufacturer', 'slug', 'porsche')->orderBy('sort_order')->pluck('slug')->all();

        $this->assertSame(['porsche-911-carrera', 'porsche-911-gt3-rs', 'porsche-taycan-turbo-gt'], $expected);
        $this->assertSame($expected, $this->vehicleLinksOn($this->porschePage()));
    }

    public function test_the_collection_follows_the_database(): void
    {
        // Proves the cards are not hard-coded: a vehicle removed from the
        // database disappears from the page.
        Vehicle::where('slug', 'porsche-911-gt3-rs')->delete();

        $this->assertSame(['porsche-911-carrera', 'porsche-taycan-turbo-gt'], $this->vehicleLinksOn($this->porschePage()));
    }

    public function test_no_other_manufacturers_vehicles_appear(): void
    {
        $html = $this->porschePage();

        foreach (Vehicle::whereRelation('manufacturer', 'slug', '!=', 'porsche')->pluck('slug') as $slug) {
            $this->assertNotContains($slug, $this->vehicleLinksOn($html));
        }
        $this->assertCount(3, $this->vehicleLinksOn($html));
    }

    public function test_vehicle_cards_link_to_their_vehicle_routes(): void
    {
        $this->get(route('manufacturers.show', 'porsche'))
            ->assertSee('href="'.route('vehicles.show', 'porsche-911-carrera').'"', false)
            ->assertSee('href="'.route('vehicles.show', 'porsche-911-gt3-rs').'"', false)
            ->assertSee('href="'.route('vehicles.show', 'porsche-taycan-turbo-gt').'"', false);
    }

    public function test_the_return_link_points_to_the_luxury_collection(): void
    {
        $this->get(route('manufacturers.show', 'porsche'))
            ->assertSee('<a href="'.route('categories.show', 'luxury').'" class="text-link mt-16">Return to luxury collection</a>', false);
    }

    public function test_the_manufacturers_link_in_the_header_is_marked_active(): void
    {
        $this->get(route('manufacturers.show', 'porsche'))
            ->assertSee('<a href="'.route('manufacturers.show', 'porsche').'" class="nav-link active">Manufacturers</a>', false);
    }

    public function test_a_manufacturer_without_a_page_shows_the_branded_404(): void
    {
        $this->get(route('manufacturers.show', 'bentley'))
            ->assertNotFound()
            ->assertSee('This chapter has not entered the exhibition.');
    }

    public function test_an_unknown_manufacturer_shows_the_branded_404(): void
    {
        $this->get('/manufacturers/no-such-maker')
            ->assertNotFound()
            ->assertSee('This chapter has not entered the exhibition.');
    }

    public function test_has_page_without_page_content_still_shows_the_404(): void
    {
        Manufacturer::where('slug', 'bentley')->update(['has_page' => true]);

        $this->get(route('manufacturers.show', 'bentley'))->assertNotFound();
    }

    public function test_another_manufacturer_can_use_the_same_page(): void
    {
        $maker = Manufacturer::create([
            'name' => 'Test Motors', 'slug' => 'test-motors', 'sort_order' => 12, 'has_page' => true,
            'founded_year' => 1999, 'founder' => 'Ada Example', 'home_city' => 'Tripoli, Libya',
        ]);
        $maker->milestones()->createMany([
            ['year' => 1999, 'title' => 'First workshop', 'description' => 'A small workshop opens.', 'sort_order' => 1],
            ['year' => 2010, 'title' => 'First car', 'description' => 'The first car is built.', 'sort_order' => 2],
        ]);
        $maker->page()->create([
            'hero_image_path' => 'images/backgrounds/detail.jpg', 'hero_image_alt' => 'Test hero',
            'tagline' => 'A test tagline.',
            'origin_title' => 'Built for', 'origin_title_emphasis' => 'testing.',
            'origin_lead' => 'Test origin lead.', 'origin_body' => 'Test origin body.',
            'timeline_eyebrow' => 'Two moments', 'timeline_title' => 'A short', 'timeline_title_emphasis' => 'history.',
            'design_title' => "Simple,\nby design.", 'design_text' => 'Test design text.',
            'engineering_title' => "Tested,\nagain.", 'engineering_text' => 'Test engineering text.',
            'gallery_image_path' => 'images/backgrounds/porsche-dark.jpg', 'gallery_image_alt' => 'Test gallery',
            'detail_image_path' => 'images/backgrounds/detail.jpg', 'detail_image_alt' => 'Test detail',
            'collection_title' => 'Two forms of', 'collection_title_emphasis' => 'testing.',
            'return_category_id' => Category::where('slug', 'sports')->value('id'),
            'return_link_text' => 'Return to sports collection',
        ]);
        foreach (['test-alpha' => 1, 'test-beta' => 2] as $slug => $order) {
            // manufacturer_id and category_id are not mass assignable (Vehicle::$fillable),
            // so the relationships are attached with associate().
            $vehicle = new Vehicle($this->vehicleAttributes($slug, $order));
            $vehicle->manufacturer()->associate($maker);
            $vehicle->category()->associate(Category::where('slug', 'sports')->first());
            $vehicle->save();
        }

        $html = $this->get(route('manufacturers.show', 'test-motors'))
            ->assertOk()
            ->assertSeeInOrder([
                'Manufacturer / 12', 'Test Motors', 'A test tagline.', '1999', 'Ada Example', 'Tripoli, Libya',
                'Built for', 'testing.', 'Test origin lead.',
                'Two moments', 'First workshop', 'First car',
                'Simple,<br />', 'by design.', 'Tested,<br />', 'again.',
                'Two forms of', 'Return to sports collection',
            ], false)
            ->assertDontSee('Ferdinand Porsche')
            ->getContent();

        $this->assertSame(['test-alpha', 'test-beta'], $this->vehicleLinksOn($html));
    }

    public function test_the_number_of_queries_does_not_grow_with_milestones_or_vehicles(): void
    {
        $countQueries = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('manufacturers.show', 'porsche'))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $before = $countQueries();

        // Three more milestones: eager loading means still the same number of queries.
        Manufacturer::where('slug', 'porsche')->first()->milestones()->createMany([
            ['year' => 2020, 'title' => 'A', 'description' => 'A.', 'sort_order' => 7],
            ['year' => 2021, 'title' => 'B', 'description' => 'B.', 'sort_order' => 8],
            ['year' => 2022, 'title' => 'C', 'description' => 'C.', 'sort_order' => 9],
        ]);

        $this->assertSame($before, $countQueries());
    }

    /** All the columns a vehicle row needs (only the card's values matter here). */
    private function vehicleAttributes(string $slug, int $order): array
    {
        return [
            'slug' => $slug, 'model' => ucfirst(str_replace('test-', '', $slug)), 'descriptor' => 'A test vehicle.',
            'power' => '300 HP', 'power_hp' => 300, 'acceleration' => '4.0 S', 'top_speed' => '160 MPH',
            'generation' => 'Test', 'headline' => 'Test.', 'tone' => 'track', 'powertrain' => 'Test',
            'torque' => 'Test', 'transmission' => 'Test', 'drivetrain' => 'Test',
            'design_text' => 'Test.', 'engineering_text' => 'Test.', 'interior_title' => 'Test', 'interior_text' => 'Test.',
            'sort_order' => 100 + $order,
        ];
    }
}
