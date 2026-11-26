<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The vehicle directory /vehicles (concept: src/pages/VehicleDirectoryPage.tsx):
 * all 33 vehicles, filterable by search, category, manufacturer and sort.
 */
class VehicleDirectoryTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    /** The vehicle cards on a page, as slugs in the order they appear (footer links ignored). */
    private function vehicleLinksOn(string $html): array
    {
        // (url() drops a trailing slash, so the "/" is added separately.)
        preg_match_all('#href="'.preg_quote(url('/vehicles'), '#').'/([a-z0-9-]+)">\s*<article#', $html, $matches);

        return $matches[1];
    }

    private function directory(array $query = []): string
    {
        return $this->get(route('vehicles.index', $query))->assertOk()->getContent();
    }

    private function counter(int $shown, int $total = 33): string
    {
        return "{$shown}<!-- --> vehicles / <!-- -->{$total}<!-- --> in archive";
    }

    public function test_the_page_shows_the_concept_introduction(): void
    {
        $this->get(route('vehicles.index'))
            ->assertOk()
            ->assertSeeInOrder([
                'The complete collection / 33',
                'Automotive', 'archive.',
                'Thirty-three distinct answers to the same question: how should a',
                'Search the complete exhibition by manufacturer, discipline or',
            ])
            ->assertSee('placeholder="Search all 33 vehicles"', false)
            ->assertSee('<section class="border-t border-border bg-[#111] py-20 md:py-28">', false);
    }

    public function test_the_directory_works_without_a_vehicles_item_in_the_header(): void
    {
        // The header no longer has a Vehicles menu, but the directory itself is unchanged.
        $html = $this->get(route('vehicles.index'))
            ->assertOk()
            ->assertSee('The complete collection / 33')
            ->getContent();
        $this->assertCount(33, $this->vehicleLinksOn($html));

        $this->assertSame(1, preg_match('/<nav[^>]*aria-label="Primary"[^>]*>(.*?)<\/nav>/s', $html, $header));
        $this->assertStringNotContainsString('Vehicles', $header[1]);
        $this->assertStringNotContainsString('href="'.route('vehicles.index').'"', $header[1]);
        $this->assertStringNotContainsString('active', $header[1]); // no other item claims this page
    }

    public function test_the_counts_come_from_the_database(): void
    {
        Vehicle::where('slug', 'toyota-hilux-gr-sport')->delete();

        $this->get(route('vehicles.index'))
            ->assertSee('The complete collection / 32')
            ->assertSee('placeholder="Search all 32 vehicles"', false)
            ->assertSee($this->counter(32, 32), false);
    }

    public function test_all_vehicles_are_listed_in_curated_order(): void
    {
        $html = $this->directory();

        $this->assertSame(Vehicle::orderBy('sort_order')->pluck('slug')->all(), $this->vehicleLinksOn($html));
        $this->assertStringContainsString($this->counter(33), $html);
        $this->assertStringNotContainsString('Reset filters', $html);
    }

    public function test_the_filters_appear_in_the_concept_order_with_all_options(): void
    {
        $response = $this->get(route('vehicles.index'));

        $response->assertSeeInOrder(['Search all vehicles', '>Category<', '>Manufacturer<', '>Sort<'], false);
        $response->assertSeeInOrder(Category::orderBy('sort_order')->pluck('name')->all());
        $response->assertSeeInOrder(Manufacturer::orderBy('sort_order')->pluck('name')->all());

        // The Manufacturer dropdown holds "All" plus all eleven manufacturers
        // (not only those of one category, as on a category page).
        preg_match('#<select name="maker".*?</select>#s', $response->getContent(), $makerSelect);
        $this->assertSame(12, substr_count($makerSelect[0], '<option'));
    }

    public function test_search_matches_across_all_categories(): void
    {
        // "Ford" matches the Mustangs (sports) and the Raptors (pickups).
        $html = $this->directory(['q' => 'ford']);

        $this->assertSame([
            'ford-mustang-gt', 'ford-mustang-dark-horse', 'ford-mustang-shelby-gt500',
            'ford-f150-raptor', 'ford-f150-raptor-r', 'ford-ranger-raptor',
        ], $this->vehicleLinksOn($html));
        $this->assertStringContainsString('value="ford"', $html);
    }

    public function test_category_filter_uses_slugs(): void
    {
        $html = $this->directory(['category' => 'pickup-trucks']);

        $this->assertSame(
            Vehicle::whereRelation('category', 'slug', 'pickup-trucks')->orderBy('sort_order')->pluck('slug')->all(),
            $this->vehicleLinksOn($html),
        );
        $this->assertStringContainsString($this->counter(6), $html);
        $this->assertMatchesRegularExpression('#value="pickup-trucks"\s+selected>Pickup Trucks</option>#', $html);
    }

    public function test_manufacturer_filter_uses_slugs(): void
    {
        $html = $this->directory(['maker' => 'koenigsegg']);

        $this->assertSame(['koenigsegg-jesko', 'koenigsegg-regera', 'koenigsegg-gemera'], $this->vehicleLinksOn($html));
        $this->assertMatchesRegularExpression('#value="koenigsegg"\s+selected>Koenigsegg</option>#', $html);
    }

    public function test_sort_by_power_orders_all_vehicles_by_horsepower(): void
    {
        $html = $this->directory(['sort' => 'power']);

        $this->assertSame(
            Vehicle::orderByDesc('power_hp')->orderBy('sort_order')->pluck('slug')->all(),
            $this->vehicleLinksOn($html),
        );
    }

    public function test_sort_by_manufacturer_orders_alphabetically(): void
    {
        $slugs = $this->vehicleLinksOn($this->directory(['sort' => 'manufacturer']));

        $this->assertSame(['aston-martin-db12', 'aston-martin-dbs-superleggera', 'aston-martin-vantage'], array_slice($slugs, 0, 3));
        $this->assertSame(['toyota-hilux-gr-sport', 'toyota-tacoma-trd-pro', 'toyota-tundra-trd-pro'], array_slice($slugs, -3));
    }

    public function test_filters_combine(): void
    {
        $html = $this->directory(['category' => 'sports', 'maker' => 'bmw', 'sort' => 'power', 'q' => 'm']);

        $this->assertSame(['bmw-m5', 'bmw-m4-csl', 'bmw-m3-competition'], $this->vehicleLinksOn($html));
        $this->assertStringContainsString($this->counter(3), $html);
    }

    public function test_a_category_and_manufacturer_that_do_not_overlap_give_the_empty_state(): void
    {
        $this->get(route('vehicles.index', ['category' => 'luxury', 'maker' => 'toyota']))
            ->assertSee($this->counter(0), false)
            ->assertSee('No machines found.')
            ->assertSee('Reset the archive');
    }

    public function test_reset_link_appears_for_every_kind_of_filter(): void
    {
        foreach ([['q' => 'bmw'], ['category' => 'sports'], ['maker' => 'bmw'], ['sort' => 'power']] as $query) {
            $this->get(route('vehicles.index', $query))
                ->assertSee('<a href="'.route('vehicles.index').'" class="tech-label text-red" data-filter-reset>Reset filters</a>', false);
        }
    }

    public function test_invalid_filter_values_are_handled_like_the_concept(): void
    {
        // Unknown sort: curated order.
        $this->assertSame(
            Vehicle::orderBy('sort_order')->pluck('slug')->all(),
            $this->vehicleLinksOn($this->directory(['sort' => 'fastest'])),
        );

        // Unknown category or manufacturer: empty state.
        $this->get(route('vehicles.index', ['category' => 'boats']))->assertOk()->assertSee('No machines found.');
        $this->get(route('vehicles.index', ['maker' => 'no-such-maker']))->assertOk()->assertSee('No machines found.');

        // Search text over 100 characters: rejected.
        $this->getJson(route('vehicles.index', ['q' => str_repeat('a', 101)]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('q');
    }

    public function test_the_form_works_without_javascript(): void
    {
        $this->get(route('vehicles.index'))
            ->assertSee('<form method="get" action="'.route('vehicles.index').'"', false)
            ->assertSee('name="q"', false)
            ->assertSee('name="category"', false)
            ->assertSee('name="maker"', false)
            ->assertSee('name="sort"', false)
            ->assertSee('<noscript>', false);

        // What the form submits without JavaScript (empty values included) still works.
        $html = $this->get('/vehicles?q=&category=sports&maker=&sort=collection')->assertOk()->getContent();
        $this->assertCount(12, $this->vehicleLinksOn($html));
    }

    public function test_the_page_has_the_live_filtering_hooks(): void
    {
        // collection-filters.js looks for these attributes (the same as on the category pages).
        $this->get(route('vehicles.index', ['q' => 'zzzz']))
            ->assertSee('data-collection-filters', false)
            ->assertSee('<div data-collection-results>', false)
            ->assertSee('class="text-link mt-7" data-filter-reset>Reset the archive</a>', false);
    }

    public function test_background_requests_receive_only_the_results_fragment(): void
    {
        $response = $this->get(route('vehicles.index', ['category' => 'sports']), ['X-Fragment' => 'vehicle-results']);

        $response->assertOk()
            ->assertSee($this->counter(12), false)
            ->assertDontSee('<html', false)
            ->assertDontSee('<form', false);
        $this->assertCount(12, $this->vehicleLinksOn($response->getContent()));
    }

    public function test_the_number_of_queries_does_not_grow_with_the_number_of_cards(): void
    {
        $countQueries = function (array $query): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('vehicles.index', $query))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        // 6 cards and 33 cards use the same number of queries.
        $this->assertSame($countQueries(['category' => 'pickup-trucks']), $countQueries([]));
    }

    public function test_the_directory_links_the_jesko_to_its_experience_page(): void
    {
        // Single vehicle pages arrived in Stage 6 (see VehiclePageTest and JeskoPageTest).
        $this->get(route('vehicles.index'))
            ->assertSee('href="'.route('vehicles.show', 'koenigsegg-jesko').'"', false);

        $this->get('/vehicles/koenigsegg-jesko')
            ->assertOk()
            ->assertSee('Vehicle experience / 13');
    }
}
