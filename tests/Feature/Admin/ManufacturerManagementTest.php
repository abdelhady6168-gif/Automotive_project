<?php

namespace Tests\Feature\Admin;

use App\Models\AdminActivity;
use App\Models\Manufacturer;
use App\Models\ManufacturerPage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Manufacturer management in the Admin Panel (Admin\ManufacturerController, /admin/manufacturers).
 */
class ManufacturerManagementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function admin(): User
    {
        return User::where('email', config('admin.email'))->firstOrFail();
    }

    private function validData(array $overrides = []): array
    {
        return [
            'name' => 'Lotus', 'slug' => 'lotus', 'sort_order' => 12, 'has_page' => '0',
            'founded_year' => '', 'founder' => '', 'home_city' => '',
            ...$overrides,
        ];
    }

    /** Porsche's current values, as the edit form would send them. */
    private function porscheForm(array $overrides = []): array
    {
        $porsche = Manufacturer::where('slug', 'porsche')->firstOrFail();

        return [...$porsche->only(['name', 'slug', 'sort_order', 'founded_year', 'founder', 'home_city']), 'has_page' => '1', ...$overrides];
    }

    public function test_guests_are_redirected_and_normal_users_are_refused(): void
    {
        $this->get(route('admin.manufacturers.show', 'porsche'))->assertRedirect(route('admin.login'));

        $visitor = User::factory()->create();
        $this->actingAs($visitor)->get(route('admin.manufacturers.index'))->assertForbidden();
        $this->actingAs($visitor)->put(route('admin.manufacturers.update', 'porsche'), $this->porscheForm(['name' => 'Hacked']))->assertForbidden();
        $this->actingAs($visitor)->get('/admin/manufacturers/no-such-maker')->assertForbidden(); // 403, not 404: reveals nothing
        $this->assertDatabaseHas('manufacturers', ['slug' => 'porsche', 'name' => 'Porsche']);
    }

    public function test_the_list_shows_every_manufacturer_with_counts_and_page_status(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.manufacturers.index'))->assertOk();

        $this->assertSame(11, Manufacturer::count());
        foreach (Manufacturer::withCount('vehicles')->get() as $manufacturer) {
            $response->assertSeeInOrder([$manufacturer->name, $manufacturer->slug, (string) $manufacturer->vehicles_count]);
        }
        $response->assertSeeInOrder(['Porsche', 'porsche', '3', '6', 'Published']); // 3 vehicles, 6 milestones
    }

    public function test_the_details_page_shows_vehicles_milestones_and_the_page_link(): void
    {
        $this->actingAs($this->admin())->get(route('admin.manufacturers.show', 'porsche'))
            ->assertOk()
            ->assertSeeInOrder(['1931', 'Engineering begins', '1948', 'The first Porsche', '2019', 'Electric performance'])
            ->assertSee('911 GT3 RS')
            ->assertSee('href="'.route('manufacturers.show', 'porsche').'"', false)
            ->assertSee('href="'.route('admin.manufacturers.milestones.create', 'porsche').'"', false);
    }

    public function test_a_manufacturer_can_be_created(): void
    {
        $this->actingAs($this->admin())->post(route('admin.manufacturers.store'), $this->validData())
            ->assertRedirect(route('admin.manufacturers.show', 'lotus'))
            ->assertSessionHas('status', 'Manufacturer “Lotus” created.');

        $lotus = Manufacturer::where('slug', 'lotus')->firstOrFail();
        $this->assertFalse($lotus->has_page);
        $this->assertNull($lotus->founder);

        // The homepage lists it (not linked: it has no page) and counts it.
        $this->get(route('home'))->assertSee('Twelve manufacturers')->assertSeeInOrder(['Lotus', 'Archive expansion']);
    }

    public function test_a_manufacturer_can_be_edited(): void
    {
        $this->actingAs($this->admin())
            ->put(route('admin.manufacturers.update', 'porsche'), $this->porscheForm(['home_city' => 'Zuffenhausen, Stuttgart']))
            ->assertRedirect(route('admin.manufacturers.show', 'porsche'))
            ->assertSessionHas('status', 'Changes saved.');

        $this->get(route('manufacturers.show', 'porsche'))->assertOk()->assertSee('Zuffenhausen, Stuttgart');
    }

    public function test_validation_and_unique_names_and_slugs(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.manufacturers.store'), $this->validData(['name' => '', 'slug' => 'Not A Slug!', 'sort_order' => 'x', 'founded_year' => 1700]))
            ->assertSessionHasErrors(['name', 'sort_order', 'founded_year']);

        $this->actingAs($this->admin())
            ->post(route('admin.manufacturers.store'), $this->validData(['name' => 'Porsche', 'slug' => 'bmw']))
            ->assertSessionHasErrors(['name' => 'The name has already been taken.', 'slug' => 'The slug has already been taken.']);

        // Saving Porsche with its own name and slug is fine.
        $this->actingAs($this->admin())->put(route('admin.manufacturers.update', 'porsche'), $this->porscheForm())->assertSessionHasNoErrors();
        $this->assertSame(11, Manufacturer::count());
    }

    public function test_a_page_cannot_be_published_without_page_content(): void
    {
        // Bentley has no page content: publishing it would create a homepage link to a 404.
        $bentley = Manufacturer::where('slug', 'bentley')->firstOrFail();

        $this->actingAs($this->admin())
            ->put(route('admin.manufacturers.update', $bentley), [...$bentley->only(['name', 'slug', 'sort_order']), 'has_page' => '1',
                'founded_year' => 1919, 'founder' => 'W. O. Bentley', 'home_city' => 'Crewe'])
            ->assertSessionHasErrors(['has_page' => 'A manufacturer page can only be published once its page content exists.']);

        $this->assertFalse($bentley->fresh()->has_page);
    }

    public function test_a_published_page_requires_its_header_facts(): void
    {
        $this->actingAs($this->admin())
            ->put(route('admin.manufacturers.update', 'porsche'), $this->porscheForm(['founder' => '', 'home_city' => '']))
            ->assertSessionHasErrors(['founder', 'home_city']);

        $this->assertSame('Ferdinand Porsche', Manufacturer::where('slug', 'porsche')->value('founder'));
    }

    public function test_porsches_page_survives_editing_and_can_be_unpublished_and_republished(): void
    {
        $page = ManufacturerPage::firstOrFail();

        $this->actingAs($this->admin())->put(route('admin.manufacturers.update', 'porsche'), $this->porscheForm(['has_page' => '0']));
        $this->get(route('manufacturers.show', 'porsche'))->assertNotFound();
        $this->assertModelExists($page); // the content is kept

        $this->actingAs($this->admin())->put(route('admin.manufacturers.update', 'porsche'), $this->porscheForm(['has_page' => '1']));
        $this->get(route('manufacturers.show', 'porsche'))->assertOk()->assertSee('Engineering as');
    }

    public function test_a_manufacturer_with_vehicles_cannot_be_deleted(): void
    {
        $this->actingAs($this->admin())
            ->from(route('admin.manufacturers.show', 'porsche'))
            ->delete(route('admin.manufacturers.destroy', 'porsche'))
            ->assertRedirect(route('admin.manufacturers.show', 'porsche'))
            ->assertSessionHas('error', '“Porsche” cannot be deleted: 3 vehicles still belong to it. Remove or reassign them first.');

        $this->assertDatabaseHas('manufacturers', ['slug' => 'porsche']);
        $this->assertSame(6, Manufacturer::where('slug', 'porsche')->first()->milestones()->count());
        $this->get(route('manufacturers.show', 'porsche'))->assertOk();
    }

    public function test_a_manufacturer_without_vehicles_is_deleted_with_its_milestones(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.manufacturers.store'), $this->validData());
        $this->actingAs($admin)->post(route('admin.manufacturers.milestones.store', 'lotus'), ['year' => 1948, 'title' => 'Lotus Mk I', 'description' => 'The first car.']);

        $this->actingAs($admin)->delete(route('admin.manufacturers.destroy', 'lotus'))
            ->assertRedirect(route('admin.manufacturers.index'))
            ->assertSessionHas('status', 'Manufacturer “Lotus” deleted.');

        $this->assertDatabaseMissing('manufacturers', ['slug' => 'lotus']);
        $this->assertDatabaseMissing('manufacturer_milestones', ['title' => 'Lotus Mk I']); // cascade
        $this->assertSame(11, Manufacturer::count());
    }

    public function test_changes_are_recorded_in_the_activity_log(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.manufacturers.store'), $this->validData());
        $this->actingAs($admin)->put(route('admin.manufacturers.update', 'lotus'), $this->validData(['founder' => 'Colin Chapman']));
        $this->actingAs($admin)->delete(route('admin.manufacturers.destroy', 'lotus'));

        $this->assertSame(['created', 'updated', 'deleted'], AdminActivity::orderBy('id')->pluck('action')->all());
        $this->assertSame(['manufacturer'], AdminActivity::distinct()->pluck('subject_type')->all());
        $this->assertSame(route('admin.manufacturers.show', 'lotus'), AdminActivity::where('action', 'created')->value('subject_url'));
    }
}
