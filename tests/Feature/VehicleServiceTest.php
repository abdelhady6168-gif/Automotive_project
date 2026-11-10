<?php

namespace Tests\Feature;

use App\DTOs\VehicleFilters;
use App\Enums\VehicleSort;
use App\Models\Category;
use App\Models\Vehicle;
use App\Services\VehicleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Checks that searching, filtering and sorting in the database behave
 * exactly like the concept's client-side JavaScript did.
 */
class VehicleServiceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private VehicleService $service;

    protected function setUp(): void
    {
        parent::setUp();
        // Ask Laravel's service container for the service, as a controller would receive it.
        $this->service = $this->app->make(VehicleService::class);
    }

    /** @return list<string> */
    private function slugs(VehicleFilters $filters): array
    {
        return $this->service->filter($filters)->pluck('slug')->all();
    }

    /** @return list<string> Curated order, straight from the seeder data file. */
    private function curatedSlugs(): array
    {
        return array_column(require database_path('seeders/data/vehicles.php'), 'slug');
    }

    public function test_no_filters_returns_all_vehicles_in_curated_order(): void
    {
        $this->assertSame($this->curatedSlugs(), $this->slugs(new VehicleFilters));
    }

    public function test_results_are_vehicle_models_with_their_manufacturer_loaded(): void
    {
        $first = $this->service->filter(new VehicleFilters)->first();

        $this->assertInstanceOf(Vehicle::class, $first);
        $this->assertTrue($first->relationLoaded('manufacturer'));
        $this->assertSame('Aston Martin', $first->manufacturer->name);
    }

    public function test_filter_by_category(): void
    {
        $slugs = $this->slugs(new VehicleFilters(categorySlug: 'pickup-trucks'));

        $this->assertSame([
            'ford-f150-raptor', 'ford-f150-raptor-r', 'ford-ranger-raptor',
            'toyota-tundra-trd-pro', 'toyota-tacoma-trd-pro', 'toyota-hilux-gr-sport',
        ], $slugs);
    }

    public function test_filter_by_manufacturer(): void
    {
        $this->assertSame(
            ['porsche-911-carrera', 'porsche-911-gt3-rs', 'porsche-taycan-turbo-gt'],
            $this->slugs(new VehicleFilters(manufacturerSlug: 'porsche')),
        );
    }

    public function test_search_matches_across_manufacturer_and_model(): void
    {
        $this->assertSame(
            ['porsche-911-carrera', 'porsche-911-gt3-rs'],
            $this->slugs(new VehicleFilters(searchTerm: 'porsche 911')),
        );
    }

    public function test_search_is_case_insensitive(): void
    {
        $this->assertSame(['koenigsegg-jesko'], $this->slugs(new VehicleFilters(searchTerm: 'JeSkO')));
    }

    public function test_like_wildcards_in_the_search_are_treated_as_plain_text(): void
    {
        // Unescaped, "%" and "_" would match every vehicle.
        $this->assertSame([], $this->slugs(new VehicleFilters(searchTerm: '%')));
        $this->assertSame([], $this->slugs(new VehicleFilters(searchTerm: '_')));
    }

    public function test_sql_in_the_search_term_is_treated_as_plain_text(): void
    {
        $this->assertSame([], $this->slugs(new VehicleFilters(searchTerm: "' OR 1=1 --")));
        $this->assertSame([], $this->slugs(new VehicleFilters(searchTerm: "'; DROP TABLE vehicles; --")));
        $this->assertSame(33, Vehicle::count());
    }

    public function test_filters_combine(): void
    {
        $slugs = $this->slugs(new VehicleFilters(
            searchTerm: 'raptor',
            manufacturerSlug: 'ford',
            categorySlug: 'pickup-trucks',
        ));

        $this->assertSame(['ford-f150-raptor', 'ford-f150-raptor-r', 'ford-ranger-raptor'], $slugs);
        $this->assertSame([], $this->slugs(new VehicleFilters(manufacturerSlug: 'toyota', categorySlug: 'sports')));
    }

    public function test_sort_by_power_matches_the_concept(): void
    {
        // Expected order computed independently: highest power first, ties keep curated order.
        $records = require database_path('seeders/data/vehicles.php');
        usort($records, fn (array $a, array $b) => $b['power_hp'] <=> $a['power_hp']); // usort is stable in PHP 8

        $actual = $this->slugs(new VehicleFilters(sort: VehicleSort::Power));

        $this->assertSame(array_column($records, 'slug'), $actual);
        $this->assertSame('koenigsegg-gemera', $actual[0]);
    }

    public function test_sort_by_manufacturer_matches_the_concept(): void
    {
        // Order produced by the concept's JavaScript localeCompare sort.
        $expected = [
            'aston-martin-db12', 'aston-martin-dbs-superleggera', 'aston-martin-vantage',
            'bentley-bentayga', 'bentley-continental-gt', 'bentley-flying-spur',
            'bmw-m3-competition', 'bmw-m4-csl', 'bmw-m5',
            'chevrolet-camaro-zl1', 'chevrolet-corvette-z06', 'chevrolet-corvette-zr1',
            'dodge-challenger-srt-hellcat', 'dodge-charger-daytona', 'dodge-viper-acr',
            'ford-f150-raptor', 'ford-f150-raptor-r', 'ford-ranger-raptor',
            'ford-mustang-dark-horse', 'ford-mustang-gt', 'ford-mustang-shelby-gt500',
            'koenigsegg-gemera', 'koenigsegg-jesko', 'koenigsegg-regera',
            'porsche-911-carrera', 'porsche-911-gt3-rs', 'porsche-taycan-turbo-gt',
            'range-rover', 'range-rover-sport', 'range-rover-velar',
            'toyota-hilux-gr-sport', 'toyota-tacoma-trd-pro', 'toyota-tundra-trd-pro',
        ];

        $this->assertSame($expected, $this->slugs(new VehicleFilters(sort: VehicleSort::Manufacturer)));
    }

    public function test_quick_search_without_a_term_shows_the_first_six_vehicles(): void
    {
        $this->assertSame(
            array_slice($this->curatedSlugs(), 0, 6),
            $this->service->quickSearch('  ')->pluck('slug')->all(),
        );
    }

    public function test_quick_search_returns_at_most_eight_matches(): void
    {
        $this->assertCount(8, $this->service->quickSearch('a'));
        $this->assertSame(['dodge-viper-acr'], $this->service->quickSearch('viper')->pluck('slug')->all());
    }

    public function test_related_vehicles_prefer_the_same_manufacturer(): void
    {
        $jesko = Vehicle::where('slug', 'koenigsegg-jesko')->firstOrFail();

        // Matches the concept: the two other Koenigseggs, then the first luxury car.
        $this->assertSame(
            ['koenigsegg-regera', 'koenigsegg-gemera', 'aston-martin-db12'],
            $this->service->relatedTo($jesko)->pluck('slug')->all(),
        );
    }

    public function test_manufacturer_dropdown_lists_only_makers_in_the_category(): void
    {
        $pickups = Category::where('slug', 'pickup-trucks')->firstOrFail();

        $this->assertSame(['Ford', 'Toyota'], $this->service->manufacturersFor($pickups)->pluck('name')->all());
        $this->assertCount(11, $this->service->manufacturersFor());
    }
}
