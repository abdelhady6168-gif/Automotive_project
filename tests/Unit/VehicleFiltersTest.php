<?php

namespace Tests\Unit;

use App\DTOs\VehicleFilters;
use App\Enums\VehicleSort;
use PHPUnit\Framework\TestCase;

/**
 * The DTO has no database dependency, so these are plain unit tests.
 */
class VehicleFiltersTest extends TestCase
{
    public function test_defaults_mean_no_filtering(): void
    {
        $filters = new VehicleFilters;

        $this->assertNull($filters->getSearchTerm());
        $this->assertNull($filters->getManufacturerSlug());
        $this->assertNull($filters->getCategorySlug());
        $this->assertSame(VehicleSort::Curated, $filters->getSort());
        $this->assertFalse($filters->isCustomised());
    }

    public function test_search_term_is_trimmed_and_blank_terms_are_ignored(): void
    {
        $this->assertSame('jesko', (new VehicleFilters('  jesko  '))->getSearchTerm());
        $this->assertNull((new VehicleFilters('   '))->getSearchTerm());
        $this->assertNull((new VehicleFilters(''))->getSearchTerm());
    }

    public function test_from_array_maps_the_query_string_names(): void
    {
        $filters = VehicleFilters::fromArray([
            'q' => 'raptor',
            'maker' => 'ford',
            'category' => 'pickup-trucks',
            'sort' => 'power',
        ]);

        $this->assertSame('raptor', $filters->getSearchTerm());
        $this->assertSame('ford', $filters->getManufacturerSlug());
        $this->assertSame('pickup-trucks', $filters->getCategorySlug());
        $this->assertSame(VehicleSort::Power, $filters->getSort());
    }

    public function test_unknown_sort_falls_back_to_curated(): void
    {
        $this->assertSame(VehicleSort::Curated, VehicleFilters::fromArray(['sort' => 'price'])->getSort());
        $this->assertSame(VehicleSort::Curated, VehicleFilters::fromArray([])->getSort());
    }

    public function test_is_customised_ignores_the_fixed_category(): void
    {
        $this->assertFalse((new VehicleFilters(categorySlug: 'luxury'))->isCustomised());
        $this->assertTrue((new VehicleFilters(searchTerm: 'db12'))->isCustomised());
        $this->assertTrue((new VehicleFilters(manufacturerSlug: 'bmw'))->isCustomised());
        $this->assertTrue((new VehicleFilters(sort: VehicleSort::Power))->isCustomised());
    }

    public function test_for_category_keeps_the_other_choices(): void
    {
        $original = new VehicleFilters('m', 'bmw', null, VehicleSort::Power);
        $copy = $original->forCategory('sports');

        $this->assertSame('sports', $copy->getCategorySlug());
        $this->assertSame('m', $copy->getSearchTerm());
        $this->assertSame('bmw', $copy->getManufacturerSlug());
        $this->assertSame(VehicleSort::Power, $copy->getSort());
        $this->assertNull($original->getCategorySlug(), 'The original object must not change.');
    }
}
