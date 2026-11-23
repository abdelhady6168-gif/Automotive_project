<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The concept's "Road closed." page, and the named routes for pages that
 * later stages will build (they show that page until then).
 */
class NotFoundPageTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_unknown_urls_show_the_branded_404_inside_the_layout(): void
    {
        $this->get('/this-page-does-not-exist')
            ->assertNotFound()
            ->assertSee('404 / Route not found')
            ->assertSee('closed.')
            ->assertSee('This chapter has not entered the exhibition.')
            ->assertSee('Return home')
            ->assertSee('aria-label="Primary"', false)   // header present
            ->assertSee('Image credits +');              // footer present
    }

    public function test_future_routes_use_the_final_names_and_urls(): void
    {
        $this->assertSame(url('/categories/luxury'), route('categories.show', 'luxury'));
        $this->assertSame(url('/vehicles'), route('vehicles.index'));
        $this->assertSame(url('/vehicles/koenigsegg-jesko'), route('vehicles.show', 'koenigsegg-jesko'));
        $this->assertSame(url('/manufacturers/porsche'), route('manufacturers.show', 'porsche'));
    }

    public function test_future_pages_show_the_branded_404_until_they_are_built(): void
    {
        // (Category pages: Stage 3, see CategoryPageTest. Vehicle directory: Stage 4, see
        // VehicleDirectoryTest. Porsche page: Stage 5, see ManufacturerPageTest.
        // Jesko experience: Stage 6C, see JeskoPageTest.)
        foreach (['/manufacturers/bentley'] as $url) {
            $this->get($url)->assertNotFound()->assertSee('This chapter has not entered the exhibition.');
        }
    }
}
