<?php

namespace Tests\Feature;

use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The shared layout (header, navigation, mobile menu, footer, overlays)
 * renders the concept's content on every page.
 */
class SiteLayoutTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_header_contains_the_concept_navigation(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk()
            ->assertSee('Skip to content')
            ->assertSee('aria-label="Automotive home"', false)
            ->assertSeeInOrder(['Home', 'Categories', 'Manufacturers', 'Compare', 'About Us'])
            ->assertSee('aria-label="Search the collection"', false)
            ->assertSee('aria-label="Open menu"', false)
            ->assertSee('<main id="main">', false);
    }

    /** The HTML of one <nav> in the header, found by its aria-label. */
    private function navigation(string $html, string $label): string
    {
        $this->assertSame(1, preg_match('/<nav[^>]*aria-label="'.$label.'"[^>]*>(.*?)<\/nav>/s', $html, $match), "Navigation [{$label}] not found");

        return $match[1];
    }

    public function test_the_header_has_no_vehicles_menu_but_the_vehicle_pages_remain(): void
    {
        $html = $this->get(route('home'))->getContent();

        foreach (['Primary', 'Mobile primary'] as $label) {
            $nav = $this->navigation($html, $label);
            $this->assertStringNotContainsString('Vehicles', $nav, "[{$label}] still has a Vehicles entry");
            $this->assertStringNotContainsString('href="'.route('vehicles.index').'"', $nav);
            $this->assertStringContainsString('Categories', $nav);
        }

        // Only the menu entry is gone: the archive, the collections and the vehicle pages still work.
        $this->get(route('vehicles.index'))->assertOk();
        $this->get(route('categories.show', 'luxury'))->assertOk();
        $this->get(route('vehicles.show', 'aston-martin-db12'))->assertOk();
    }

    public function test_category_menus_link_to_every_collection_from_the_database(): void
    {
        $response = $this->get(route('home'));

        foreach (Category::orderBy('sort_order')->get() as $category) {
            $response->assertSee($category->name)
                ->assertSee('href="'.route('categories.show', $category).'"', false);
        }

        $response->assertSeeInOrder(['Luxury Cars', 'Sports Cars', 'Pickup Trucks'])
            ->assertSee('href="'.route('manufacturers.show', 'porsche').'"', false)
            ->assertSee('href="'.route('home').'#about"', false);
    }

    public function test_menu_labels_follow_the_database(): void
    {
        // Proves the navigation is read from the categories table, not hard-coded.
        Category::where('slug', 'luxury')->update(['name' => 'Grand Touring']);

        $this->get(route('home'))->assertSee('Grand Touring')->assertDontSee('Luxury Cars');
    }

    public function test_home_link_is_marked_active_on_the_homepage(): void
    {
        $this->get(route('home'))->assertSee('class="nav-link active"', false);
    }

    public function test_mobile_menu_has_the_five_numbered_entries(): void
    {
        $this->get(route('home'))
            ->assertSee('id="mobile-menu"', false)
            ->assertSee('aria-label="Mobile primary"', false)
            ->assertSeeInOrder(['<span>01</span>Home', '02', 'Categories', '<span>03</span>Manufacturers', '<span>04</span>Compare', '<span>05</span>About Us'], false)
            ->assertDontSee('<span>06</span>', false);
    }

    public function test_footer_shows_concept_text_collection_size_and_all_image_credits(): void
    {
        $response = $this->get(route('home'));

        $response->assertSee('An independent digital exhibition celebrating the engineering,', false)
            ->assertSee('Collection / 33')
            ->assertSeeInOrder(['Luxury collection', 'Sports collection', 'Pickup collection', 'Jesko study'])
            ->assertSee('href="'.route('vehicles.show', 'koenigsegg-jesko').'"', false)
            ->assertSee('Image credits +')
            ->assertSee('© 2026 Automotive Exhibition')
            ->assertSee('Design. Engineering. Motion.');

        foreach (config('site_media.credits') as $credit) {
            // assertSeeText compares the visible text, ignoring the <!-- --> text-node markers.
            $response->assertSeeText($credit['creator'].' / '.$credit['source_name'].' — '.$credit['subject']);
        }
    }

    public function test_search_and_compare_overlays_are_present(): void
    {
        $this->get(route('home'))
            ->assertSee('id="search-dialog"', false)
            ->assertSee('data-search-url="'.route('search').'"', false)
            ->assertSee('Search the collection')
            ->assertSee('placeholder="Manufacturer or model"', false)
            ->assertSee('id="compare-dialog"', false)
            ->assertSee('Archive expansion')
            ->assertSee('engineered clearly.')
            ->assertSee('Return to exhibition');
    }

    public function test_page_head_uses_the_concept_title_and_is_not_indexed(): void
    {
        $this->get(route('home'))
            ->assertSee('<title>AUTOMOTIVE — The Cinematic Automotive Experience</title>', false)
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    }
}
