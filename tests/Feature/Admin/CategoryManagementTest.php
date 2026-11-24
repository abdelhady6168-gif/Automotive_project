<?php

namespace Tests\Feature\Admin;

use App\Models\AdminActivity;
use App\Models\Category;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Category management in the Admin Panel (Admin\CategoryController, /admin/categories).
 */
class CategoryManagementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function admin(): User
    {
        return User::where('email', config('admin.email'))->firstOrFail();
    }

    /** A complete, valid form submission. */
    private function validData(array $overrides = []): array
    {
        return [
            'name' => 'Grand Tourers',
            'slug' => 'grand-tourers',
            'headline' => 'Distance, dispatched.',
            'intro' => 'Long-distance cars built for pace and comfort.',
            'chapter_title' => 'The long road.',
            'title_style' => 'serif',
            'hero_image_path' => 'images/categories/luxury-studio.jpg',
            'hero_image_alt' => 'Grand tourer in a dark studio',
            'sort_order' => 4,
            ...$overrides,
        ];
    }

    public function test_guests_are_redirected_and_normal_users_are_refused(): void
    {
        $this->get(route('admin.categories.index'))->assertRedirect(route('admin.login'));
        $this->post(route('admin.categories.store'), $this->validData())->assertRedirect(route('admin.login'));

        $visitor = User::factory()->create();
        $this->actingAs($visitor)->get(route('admin.categories.index'))->assertForbidden();
        $this->actingAs($visitor)->post(route('admin.categories.store'), $this->validData())->assertForbidden();
        $this->actingAs($visitor)->delete(route('admin.categories.destroy', 'luxury'))->assertForbidden();
        $this->assertSame(3, Category::count());
    }

    public function test_the_list_shows_every_category_with_its_vehicle_count(): void
    {
        $response = $this->actingAs($this->admin())->get(route('admin.categories.index'))->assertOk();

        foreach (Category::withCount('vehicles')->orderBy('sort_order')->get() as $category) {
            $response->assertSee($category->name)->assertSee($category->slug);
            $response->assertSeeInOrder([$category->name, $category->slug, (string) $category->vehicles_count]);
        }
        $response->assertSee('href="'.route('admin.categories.create').'"', false);
    }

    public function test_the_details_page_lists_the_category_and_its_vehicles(): void
    {
        $category = Category::where('slug', 'pickup-trucks')->firstOrFail();

        $response = $this->actingAs($this->admin())->get(route('admin.categories.show', $category))
            ->assertOk()
            ->assertSee($category->headline)
            ->assertSee('href="'.route('categories.show', $category).'"', false);

        foreach ($category->vehicles as $vehicle) {
            $response->assertSee($vehicle->model);
        }
    }

    public function test_a_category_can_be_created(): void
    {
        $this->actingAs($this->admin())->post(route('admin.categories.store'), $this->validData())
            ->assertRedirect(route('admin.categories.show', 'grand-tourers'))
            ->assertSessionHas('status', 'Category “Grand Tourers” created.');

        $this->assertDatabaseHas('categories', ['slug' => 'grand-tourers', 'name' => 'Grand Tourers', 'title_style' => 'serif']);

        // It is immediately a working public page and part of the homepage.
        $this->get(route('categories.show', 'grand-tourers'))->assertOk()->assertSee('Distance, dispatched.');
        $this->get(route('home'))->assertSee('Four disciplines')->assertSee('The long road.');
    }

    public function test_an_empty_slug_is_made_from_the_name(): void
    {
        $this->actingAs($this->admin())->post(route('admin.categories.store'), $this->validData(['slug' => '', 'name' => 'Electric Icons']));

        $this->assertDatabaseHas('categories', ['slug' => 'electric-icons']);
    }

    public function test_a_category_can_be_edited_and_existing_records_keep_their_data(): void
    {
        $sports = Category::where('slug', 'sports')->firstOrFail();

        $this->actingAs($this->admin())->get(route('admin.categories.edit', $sports))
            ->assertOk()
            ->assertSee('value="'.$sports->headline.'"', false)
            ->assertSee('name="_method" value="PUT"', false);

        $this->actingAs($this->admin())
            ->put(route('admin.categories.update', $sports), [...$sports->only(array_keys($this->validData())), 'intro' => 'An edited introduction.'])
            ->assertRedirect(route('admin.categories.show', 'sports'))
            ->assertSessionHas('status', 'Changes saved.');

        $sports->refresh();
        $this->assertSame('An edited introduction.', $sports->intro);
        $this->assertSame('sports', $sports->slug); // unchanged fields keep their values
        $this->get(route('categories.show', 'sports'))->assertSee('An edited introduction.');
    }

    public function test_validation_rejects_missing_and_invalid_fields(): void
    {
        $this->actingAs($this->admin())
            ->from(route('admin.categories.create'))
            ->post(route('admin.categories.store'), [
                'name' => '', 'slug' => '', 'headline' => '', 'intro' => '', 'chapter_title' => '',
                'title_style' => 'comic-sans', 'hero_image_path' => '../../.env', 'hero_image_alt' => '', 'sort_order' => 0,
            ])
            ->assertRedirect(route('admin.categories.create'))
            ->assertSessionHasErrors([
                'name', 'slug', 'headline', 'intro', 'chapter_title', 'title_style',
                'hero_image_path' => 'Choose one of the listed photographs.', 'hero_image_alt', 'sort_order',
            ]);

        $this->assertSame(3, Category::count());
    }

    public function test_slugs_must_be_unique_but_a_category_may_keep_its_own(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.categories.store'), $this->validData(['slug' => 'luxury']))
            ->assertSessionHasErrors(['slug' => 'The slug has already been taken.']);

        $luxury = Category::where('slug', 'luxury')->firstOrFail();
        $this->actingAs($this->admin())
            ->put(route('admin.categories.update', $luxury), $luxury->only(array_keys($this->validData())))
            ->assertSessionHasNoErrors();
    }

    public function test_a_category_with_vehicles_cannot_be_deleted(): void
    {
        $luxury = Category::where('slug', 'luxury')->firstOrFail();
        $count = $luxury->vehicles()->count();

        $this->actingAs($this->admin())
            ->from(route('admin.categories.index'))
            ->delete(route('admin.categories.destroy', $luxury))
            ->assertRedirect(route('admin.categories.index'))
            ->assertSessionHas('error', "“Luxury Cars” cannot be deleted: {$count} vehicles still belong to it. Move them to another category first.");

        $this->assertModelExists($luxury);
        $this->assertSame($count, Vehicle::where('category_id', $luxury->id)->count());
    }

    public function test_an_empty_category_can_be_deleted(): void
    {
        $this->actingAs($this->admin())->post(route('admin.categories.store'), $this->validData());

        $this->actingAs($this->admin())
            ->delete(route('admin.categories.destroy', 'grand-tourers'))
            ->assertRedirect(route('admin.categories.index'))
            ->assertSessionHas('status', 'Category “Grand Tourers” deleted.');

        $this->assertDatabaseMissing('categories', ['slug' => 'grand-tourers']);
        $this->assertSame(3, Category::count());
    }

    public function test_every_change_is_recorded_in_the_activity_log(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.categories.store'), $this->validData());
        $this->actingAs($admin)->put(route('admin.categories.update', 'grand-tourers'), $this->validData(['name' => 'GT Cars']));
        $this->actingAs($admin)->delete(route('admin.categories.destroy', 'grand-tourers'));

        $this->assertSame(
            [['created', 'Grand Tourers'], ['updated', 'GT Cars'], ['deleted', 'GT Cars']],
            AdminActivity::orderBy('id')->get()->map(fn ($entry) => [$entry->action, $entry->subject_label])->all(),
        );
        $this->assertSame(['category'], AdminActivity::distinct()->pluck('subject_type')->all());
        $this->assertNull(AdminActivity::where('action', 'deleted')->value('subject_url')); // nothing left to link to

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertSeeInOrder(['deleted', 'GT Cars', 'updated', 'created']);
    }

    public function test_the_forms_carry_csrf_tokens_and_delete_confirmations(): void
    {
        $this->actingAs($this->admin())->get(route('admin.categories.index'))
            ->assertSee('name="_method" value="DELETE"', false)
            ->assertSee('data-confirm="Delete the category “Luxury Cars”? This cannot be undone."', false)
            ->assertSee('name="_token"', false);
    }
}
