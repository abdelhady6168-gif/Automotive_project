<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The three collection pages (concept: src/pages/CategoryPage.tsx): content from
 * the categories table, the right vehicles in curated order, the previous/next
 * arrows, and the filter bar (search, manufacturer, sort, reset, empty state).
 */
class CategoryPageTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    /** Vehicle slugs of a category in curated order, straight from the database. */
    private function curatedSlugs(string $categorySlug): array
    {
        return Vehicle::whereRelation('category', 'slug', $categorySlug)
            ->orderBy('sort_order')->pluck('slug')->all();
    }

    /**
     * The vehicle cards on a page, as slugs in the order they appear. Only links
     * that wrap an <article> count, so the footer's "Jesko study" link is ignored.
     */
    private function vehicleLinksOn(string $html): array
    {
        // (url() drops a trailing slash, so the "/" is added separately.)
        preg_match_all('#href="'.preg_quote(url('/vehicles'), '#').'/([a-z0-9-]+)">\s*<article#', $html, $matches);

        return $matches[1];
    }

    public function test_each_category_page_shows_its_own_content(): void
    {
        foreach (Category::all() as $category) {
            $this->get(route('categories.show', $category))
                ->assertOk()
                ->assertSee($category->name)
                ->assertSee($category->headline)
                ->assertSee($category->intro)
                ->assertSee('src="'.asset($category->hero_image_path).'"', false)
                ->assertSee('alt="'.$category->hero_image_alt.'"', false);
        }
    }

    public function test_luxury_uses_the_green_background_and_serif_title(): void
    {
        $this->get(route('categories.show', 'luxury'))
            ->assertSee('<div class="bg-green">', false)
            ->assertSee('<h1 class="font-serif font-normal', false);

        $this->get(route('categories.show', 'sports'))
            ->assertSee('<div class="bg-charcoal">', false)
            ->assertSee('<h1 class="font-display font-semibold', false);
    }

    public function test_each_page_lists_exactly_its_vehicles_in_curated_order(): void
    {
        foreach (['luxury' => 15, 'sports' => 12, 'pickup-trucks' => 6] as $slug => $expectedCount) {
            $html = $this->get(route('categories.show', $slug))->getContent();

            $this->assertSame($this->curatedSlugs($slug), $this->vehicleLinksOn($html));
            $this->assertCount($expectedCount, $this->vehicleLinksOn($html));
            $this->assertStringContainsString("{$expectedCount}<!-- --> vehicles / <!-- -->{$expectedCount}<!-- --> in collection", $html);
        }
    }

    public function test_vehicle_cards_show_the_concept_details(): void
    {
        $this->get(route('categories.show', 'luxury'))
            ->assertSeeInOrder(['01', 'Experience live', 'Aston Martin', 'DB12',
                'The world’s first super tourer.', 'Power', '671 HP', '0–60', '3.5 S', 'V Max', '202 MPH']);
    }

    public function test_previous_and_next_arrows_wrap_around(): void
    {
        $expected = [
            'luxury' => ['pickup-trucks', 'sports', '01'],
            'sports' => ['luxury', 'pickup-trucks', '02'],
            'pickup-trucks' => ['sports', 'luxury', '03'],
        ];

        foreach ($expected as $slug => [$previous, $next, $number]) {
            $this->get(route('categories.show', $slug))
                ->assertSee('href="'.route('categories.show', $previous).'"', false)
                ->assertSee('href="'.route('categories.show', $next).'"', false)
                ->assertSee('Previous category: '.Category::where('slug', $previous)->value('name'))
                ->assertSee('Next category: '.Category::where('slug', $next)->value('name'))
                ->assertSee($number.'<!-- --> / 03', false)
                ->assertSee('Collection / <!-- -->'.$number, false);
        }
    }

    public function test_search_filters_within_the_category(): void
    {
        $html = $this->get(route('categories.show', ['category' => 'sports', 'q' => 'mustang']))->getContent();

        $this->assertSame(['ford-mustang-gt', 'ford-mustang-dark-horse', 'ford-mustang-shelby-gt500'], $this->vehicleLinksOn($html));
        $this->assertStringContainsString('value="mustang"', $html); // the search box keeps the term
    }

    public function test_search_never_shows_vehicles_from_another_category(): void
    {
        // "Ford" matches Mustangs (sports) and F-150s (pickups); the sports page shows only Mustangs.
        $html = $this->get(route('categories.show', ['category' => 'sports', 'q' => 'ford']))->getContent();

        $this->assertSame(['ford-mustang-gt', 'ford-mustang-dark-horse', 'ford-mustang-shelby-gt500'], $this->vehicleLinksOn($html));
    }

    public function test_manufacturer_filter_uses_slugs(): void
    {
        $html = $this->get(route('categories.show', ['category' => 'luxury', 'maker' => 'porsche']))->getContent();

        $this->assertSame(['porsche-911-carrera', 'porsche-911-gt3-rs', 'porsche-taycan-turbo-gt'], $this->vehicleLinksOn($html));
        $this->assertStringContainsString('<option class="bg-charcoal" value="porsche"'."\n", $html);
        $this->assertMatchesRegularExpression('#value="porsche"\s+selected>Porsche</option>#', $html);
    }

    public function test_manufacturer_dropdown_lists_only_makers_in_this_category(): void
    {
        $this->get(route('categories.show', 'pickup-trucks'))
            ->assertSeeInOrder(['>All</option>', '>Ford</option>', '>Toyota</option>'], false)
            ->assertDontSee('>Porsche</option>', false);
    }

    public function test_sort_by_power_orders_by_horsepower(): void
    {
        $html = $this->get(route('categories.show', ['category' => 'sports', 'sort' => 'power']))->getContent();

        $expected = Vehicle::whereRelation('category', 'slug', 'sports')
            ->orderByDesc('power_hp')->orderBy('sort_order')->pluck('slug')->all();
        $this->assertSame($expected, $this->vehicleLinksOn($html));
        $this->assertMatchesRegularExpression('#value="power"\s+selected>Power</option>#', $html);
    }

    public function test_sort_by_manufacturer_orders_alphabetically(): void
    {
        $html = $this->get(route('categories.show', ['category' => 'sports', 'sort' => 'manufacturer']))->getContent();

        $this->assertSame([
            'bmw-m3-competition', 'bmw-m4-csl', 'bmw-m5',                                   // BMW
            'chevrolet-camaro-zl1', 'chevrolet-corvette-z06', 'chevrolet-corvette-zr1',      // Chevrolet
            'dodge-challenger-srt-hellcat', 'dodge-charger-daytona', 'dodge-viper-acr',      // Dodge
            'ford-mustang-dark-horse', 'ford-mustang-gt', 'ford-mustang-shelby-gt500',       // Ford Mustang
        ], $this->vehicleLinksOn($html));
    }

    public function test_reset_link_appears_only_when_filters_are_active(): void
    {
        $this->get(route('categories.show', 'sports'))->assertDontSee('Reset filters');

        $this->get(route('categories.show', ['category' => 'sports', 'sort' => 'power']))
            ->assertSee('Reset filters')
            ->assertSee('href="'.route('categories.show', 'sports').'" class="tech-label text-red" data-filter-reset', false);
    }

    public function test_no_matches_shows_the_empty_state(): void
    {
        $this->get(route('categories.show', ['category' => 'sports', 'q' => 'zzzz']))
            ->assertOk()
            ->assertSee('0<!-- --> vehicles / <!-- -->12<!-- --> in collection', false)
            ->assertSee('No machines found.')
            ->assertSee('Reset the collection');
    }

    public function test_invalid_filter_values_are_handled_like_the_concept(): void
    {
        // Unknown sort: falls back to curated order.
        $html = $this->get(route('categories.show', ['category' => 'sports', 'sort' => 'fastest']))->assertOk()->getContent();
        $this->assertSame($this->curatedSlugs('sports'), $this->vehicleLinksOn($html));

        // Unknown manufacturer: empty state.
        $this->get(route('categories.show', ['category' => 'sports', 'maker' => 'no-such-maker']))
            ->assertOk()
            ->assertSee('No machines found.');

        // Search text over 100 characters: rejected.
        $this->getJson(route('categories.show', ['category' => 'sports', 'q' => str_repeat('a', 101)]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('q');
    }

    public function test_a_category_query_parameter_cannot_change_the_page_category(): void
    {
        // VehicleFilterRequest also accepts ?category= (for the vehicle directory),
        // but a category page always shows its own category (forCategory()).
        $html = $this->get(route('categories.show', 'sports').'?category=luxury')->getContent();

        $this->assertSame($this->curatedSlugs('sports'), $this->vehicleLinksOn($html));
        $this->assertStringNotContainsString('Reset filters', $html);
    }

    public function test_unknown_category_shows_the_branded_404(): void
    {
        $this->get('/categories/boats')
            ->assertNotFound()
            ->assertSee('This chapter has not entered the exhibition.');
    }

    public function test_background_requests_receive_only_the_results_fragment(): void
    {
        $response = $this->get(route('categories.show', ['category' => 'sports', 'q' => 'bmw']), ['X-Fragment' => 'vehicle-results']);

        $response->assertOk()
            ->assertSee('3<!-- --> vehicles / <!-- -->12<!-- --> in collection', false)
            ->assertDontSee('<html', false)          // no layout around it
            ->assertDontSee('data-collection-filters', false); // no filter bar either

        $this->assertSame(['bmw-m3-competition', 'bmw-m4-csl', 'bmw-m5'], $this->vehicleLinksOn($response->getContent()));
    }

    public function test_filter_form_works_without_javascript(): void
    {
        $this->get(route('categories.show', 'sports'))
            ->assertSee('<form method="get" action="'.route('categories.show', 'sports').'"', false)
            ->assertSee('name="q"', false)
            ->assertSee('name="maker"', false)
            ->assertSee('name="sort"', false)
            ->assertSee('<noscript>', false);

        // What the form submits without JavaScript (empty values included) still works.
        $html = $this->get('/categories/sports?q=&maker=&sort=collection')->assertOk()->getContent();
        $this->assertSame($this->curatedSlugs('sports'), $this->vehicleLinksOn($html));
    }

    public function test_the_number_of_queries_does_not_grow_with_the_number_of_cards(): void
    {
        // Eager loading (with('manufacturer') in VehicleService) means one query
        // for all manufacturers, not one per card. Luxury (15 cards) must use
        // the same number of queries as pickups (6 cards).
        $countQueries = function (string $slug): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('categories.show', $slug))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->assertSame($countQueries('pickup-trucks'), $countQueries('luxury'));
    }
}
