<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleImage;
use App\Services\VehicleService;
use App\DTOs\VehicleFilters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Vehicle management in the Admin Panel (Admin\VehicleController, /admin/vehicles).
 * Stage 7C-1: the list (search, filters, pages) and the details page.
 */
class VehicleManagementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function admin(): User
    {
        return User::where('email', config('admin.email'))->firstOrFail();
    }

    /** The model names listed on a page of the admin vehicle list, in order. */
    private function listedModels(string $html): array
    {
        preg_match_all('#href="'.preg_quote(url('/admin/vehicles'), '#').'/[a-z0-9-]+" class="mt-1 block font-display[^"]*">([^<]+)</a>#', $html, $matches);

        return array_map('html_entity_decode', $matches[1]);
    }

    public function test_guests_are_redirected_and_normal_users_are_refused(): void
    {
        $this->get(route('admin.vehicles.index'))->assertRedirect(route('admin.login'));
        $this->get(route('admin.vehicles.show', 'aston-martin-db12'))->assertRedirect(route('admin.login'));

        $visitor = User::factory()->create();
        $this->actingAs($visitor)->get(route('admin.vehicles.index'))->assertForbidden();
        $this->actingAs($visitor)->get(route('admin.vehicles.show', 'aston-martin-db12'))->assertForbidden();
    }

    public function test_the_list_shows_fifteen_vehicles_per_page_in_curated_order(): void
    {
        $curated = Vehicle::orderBy('sort_order')->pluck('model')->all();

        $first = $this->actingAs($this->admin())->get(route('admin.vehicles.index'))
            ->assertOk()
            ->assertSee('Showing 1–15 of 33 vehicles')
            ->assertSee('Page 1 of 3')
            ->getContent();
        $this->assertSame(array_slice($curated, 0, 15), $this->listedModels($first));

        $last = $this->actingAs($this->admin())->get(route('admin.vehicles.index', ['page' => 3]))
            ->assertOk()
            ->assertSee('Showing 31–33 of 33 vehicles')
            ->getContent();
        $this->assertSame(array_slice($curated, 30), $this->listedModels($last));
    }

    public function test_each_row_shows_the_category_photo_counts_and_3d_state(): void
    {
        $db12 = Vehicle::withCount(['exteriorImages', 'interiorImages'])->where('slug', 'aston-martin-db12')->firstOrFail();

        $this->actingAs($this->admin())->get(route('admin.vehicles.index'))
            ->assertSeeInOrder([
                'Aston Martin', 'DB12', 'Luxury Cars',
                $db12->exterior_images_count.' <span class="text-muted">exterior</span>',
                $db12->interior_images_count.' <span class="text-muted">interior</span>',
                'Model reserved',
            ], false)
            ->assertSee('href="'.route('vehicles.show', 'aston-martin-db12').'"', false);

        // The Jesko is on page 1 too (sort order 13): its dedicated experience.
        $this->actingAs($this->admin())->get(route('admin.vehicles.index'))
            ->assertSeeInOrder(['Jesko', 'Dedicated experience'], false);
    }

    public function test_search_uses_the_same_rules_as_the_public_directory(): void
    {
        $html = $this->actingAs($this->admin())->get(route('admin.vehicles.index', ['q' => 'porsche 911']))
            ->assertOk()
            ->assertSee('Showing 1–2 of 2 matching vehicles')
            ->getContent();

        $expected = app(VehicleService::class)->filter(VehicleFilters::fromArray(['q' => 'porsche 911']))->pluck('model')->all();
        $this->assertSame($expected, $this->listedModels($html));
        $this->assertSame(['911 Carrera', '911 GT3 RS'], $expected);
    }

    public function test_category_and_manufacturer_filters_can_be_combined(): void
    {
        $html = $this->actingAs($this->admin())->get(route('admin.vehicles.index', ['category' => 'pickup-trucks', 'maker' => 'ford']))
            ->assertOk()
            ->assertSee('<option value="pickup-trucks" selected>', false)
            ->assertSee('<option value="ford" selected>', false)
            ->getContent();

        $this->assertSame(
            Vehicle::whereRelation('category', 'slug', 'pickup-trucks')->whereRelation('manufacturer', 'slug', 'ford')->orderBy('sort_order')->pluck('model')->all(),
            $this->listedModels($html),
        );
    }

    public function test_the_filters_are_kept_in_the_page_links(): void
    {
        // A search with more than 15 results has a second page; its link keeps ?q=a.
        $matches = app(VehicleService::class)->filter(VehicleFilters::fromArray(['q' => 'a']))->count();
        $this->assertGreaterThan(15, $matches);

        $this->actingAs($this->admin())->get(route('admin.vehicles.index', ['q' => 'a']))
            ->assertSee("Showing 1–15 of {$matches} matching vehicles")
            ->assertSee('href="'.e(route('admin.vehicles.index', ['q' => 'a', 'page' => 2])).'" rel="next"', false);
    }

    public function test_no_results_shows_the_empty_state(): void
    {
        $this->actingAs($this->admin())->get(route('admin.vehicles.index', ['q' => 'zzzz']))
            ->assertOk()
            ->assertSee('No vehicles match these filters.')
            ->assertSee('href="'.route('admin.vehicles.index').'"', false);
    }

    public function test_the_details_page_shows_every_field(): void
    {
        $vehicle = Vehicle::with(['manufacturer', 'category'])->where('slug', 'bmw-m4-csl')->firstOrFail();

        $response = $this->actingAs($this->admin())->get(route('admin.vehicles.show', $vehicle))->assertOk();

        foreach (['slug', 'generation', 'power', 'acceleration', 'top_speed', 'powertrain', 'torque', 'transmission', 'drivetrain',
            'descriptor', 'headline', 'design_text', 'engineering_text', 'interior_title', 'interior_text'] as $field) {
            $response->assertSee(e($vehicle->{$field}), false);
        }
        $response->assertSee('href="'.route('admin.manufacturers.show', $vehicle->manufacturer).'"', false)
            ->assertSee('href="'.route('admin.categories.show', $vehicle->category).'"', false)
            ->assertSee('href="'.route('vehicles.show', $vehicle).'"', false)
            ->assertSee('Model reserved');
    }

    public function test_the_photographs_are_shown_in_public_order_with_their_roles_and_credits(): void
    {
        // The DB12 has four exterior photographs and no interior ones.
        $vehicle = Vehicle::where('slug', 'aston-martin-db12')->firstOrFail();
        $exterior = $vehicle->exteriorImages()->get();
        $this->assertCount(4, $exterior);

        $response = $this->actingAs($this->admin())->get(route('admin.vehicles.show', $vehicle))
            ->assertSeeInOrder(['01 · Hero', '02 · Design', '03 · Design', '04 · Exterior gallery'])
            ->assertSee('No interior photographs.');

        $response->assertSeeInOrder($exterior->map(fn (VehicleImage $image) => 'src="'.$image->url().'"')->all(), false);
        foreach ($exterior as $image) {
            $response->assertSee(e($image->creator), false)->assertSee(e($image->license), false);
        }
    }

    public function test_interior_photographs_are_listed_with_their_roles(): void
    {
        $vehicle = Vehicle::where('slug', 'koenigsegg-regera')->firstOrFail();
        $this->assertGreaterThan(0, $vehicle->interiorImages()->count());

        $this->actingAs($this->admin())->get(route('admin.vehicles.show', $vehicle))
            ->assertSeeInOrder(['Interior', '01 · Interior section']);
    }

    public function test_the_jesko_shows_its_dedicated_experience(): void
    {
        $this->actingAs($this->admin())->get(route('admin.vehicles.show', 'koenigsegg-jesko'))
            ->assertOk()
            ->assertSee('Dedicated experience');
    }

    public function test_an_unknown_vehicle_gives_404_to_the_administrator(): void
    {
        $this->actingAs($this->admin())->get('/admin/vehicles/no-such-car')->assertNotFound();
    }

    public function test_viewing_changes_nothing(): void
    {
        $before = Vehicle::orderBy('id')->get()->toArray();
        $images = VehicleImage::orderBy('id')->get()->toArray();

        $this->actingAs($this->admin())->get(route('admin.vehicles.index'));
        $this->actingAs($this->admin())->get(route('admin.vehicles.show', 'koenigsegg-jesko'));

        $this->assertSame($before, Vehicle::orderBy('id')->get()->toArray());
        $this->assertSame($images, VehicleImage::orderBy('id')->get()->toArray());
    }
}
