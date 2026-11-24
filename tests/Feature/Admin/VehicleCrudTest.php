<?php

namespace Tests\Feature\Admin;

use App\Models\AdminActivity;
use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleExperience;
use App\Models\VehicleImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Creating, editing and deleting vehicles in the Admin Panel (Stage 7C-2,
 * Admin\VehicleController store/update/destroy, Admin\VehicleRequest).
 */
class VehicleCrudTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    /** The form fields, as the edit form sends them. */
    private const FIELDS = [
        'model', 'generation', 'tone', 'sort_order', 'power', 'power_hp', 'acceleration', 'top_speed',
        'powertrain', 'torque', 'transmission', 'drivetrain', 'descriptor', 'headline',
        'design_text', 'engineering_text', 'interior_title', 'interior_text',
    ];

    private function admin(): User
    {
        return User::where('email', config('admin.email'))->firstOrFail();
    }

    /** A complete, valid new vehicle. */
    private function newVehicle(array $overrides = []): array
    {
        return [
            'manufacturer_id' => Manufacturer::where('slug', 'bmw')->value('id'),
            'category_id' => Category::where('slug', 'sports')->value('id'),
            'model' => 'M2', 'slug' => '', 'generation' => 'G87, 2023–present', 'tone' => 'track', 'sort_order' => 34,
            'power' => '473 HP', 'power_hp' => 473, 'acceleration' => '3.9 S', 'top_speed' => '177 MPH',
            'powertrain' => '3.0-litre twin-turbo inline-six', 'torque' => '406 LB-FT',
            'transmission' => '6-speed manual or 8-speed automatic', 'drivetrain' => 'Rear-wheel drive',
            'descriptor' => 'Compact, rear-driven and direct.', 'headline' => 'Small car, full M.',
            'design_text' => 'Short overhangs and wide arches give the M2 a planted, purposeful stance.',
            'engineering_text' => 'The S58 engine from the M3 and M4 in a shorter, lighter body.',
            'interior_title' => 'Driver first', 'interior_text' => 'Carbon bucket seats and a curved display put everything within reach.',
            ...$overrides,
        ];
    }

    /** A vehicle's current values, as its edit form would send them back. */
    private function formFor(Vehicle $vehicle, array $overrides = []): array
    {
        return [...$vehicle->only(self::FIELDS), 'manufacturer_id' => $vehicle->manufacturer_id, 'category_id' => $vehicle->category_id, ...$overrides];
    }

    public function test_guests_and_normal_users_cannot_change_vehicles(): void
    {
        $db12 = Vehicle::where('slug', 'aston-martin-db12')->firstOrFail();

        $this->get(route('admin.vehicles.create'))->assertRedirect(route('admin.login'));
        $this->post(route('admin.vehicles.store'), $this->newVehicle())->assertRedirect(route('admin.login'));

        $visitor = User::factory()->create();
        $this->actingAs($visitor)->post(route('admin.vehicles.store'), $this->newVehicle())->assertForbidden();
        $this->actingAs($visitor)->put(route('admin.vehicles.update', $db12), $this->formFor($db12, ['model' => 'Hacked']))->assertForbidden();
        $this->actingAs($visitor)->delete(route('admin.vehicles.destroy', $db12))->assertForbidden();

        $this->assertSame(33, Vehicle::count());
        $this->assertSame('DB12', $db12->fresh()->model);
    }

    public function test_a_vehicle_can_be_created_with_its_relationships(): void
    {
        $this->actingAs($this->admin())->get(route('admin.vehicles.create'))
            ->assertOk()
            ->assertSee('value="34"', false) // next free position
            ->assertSee('name="slug"', false);

        $this->actingAs($this->admin())->post(route('admin.vehicles.store'), $this->newVehicle())
            ->assertRedirect(route('admin.vehicles.show', 'bmw-m2'))
            ->assertSessionHas('status', 'Vehicle “BMW M2” created. Add its photographs next.');

        // The slug was made from manufacturer + model, the relationships were set.
        $vehicle = Vehicle::where('slug', 'bmw-m2')->firstOrFail();
        $this->assertSame('bmw', $vehicle->manufacturer->slug);
        $this->assertSame('sports', $vehicle->category->slug);
        $this->assertFalse($vehicle->has_3d_experience);
        $this->assertSame(34, Vehicle::count());
    }

    public function test_a_new_vehicle_works_on_the_public_site_without_photographs_or_a_3d_model(): void
    {
        $this->actingAs($this->admin())->post(route('admin.vehicles.store'), $this->newVehicle());

        $this->get(route('vehicles.show', 'bmw-m2'))
            ->assertOk()
            ->assertSee('<h1', false)
            ->assertSee('Small car, full M.')
            ->assertSee('Exterior hero photography pending authenticity review') // no photographs yet
            ->assertSee('3D model reserved')                                      // the reserved studio
            ->assertSee('/models/vehicles/bmw-m2.glb');
        $this->get(route('categories.show', 'sports'))->assertSee('M2');
        $this->get(route('vehicles.index'))->assertSee('Collection / 34', false);
    }

    public function test_an_explicit_slug_is_used_and_must_be_unique(): void
    {
        $this->actingAs($this->admin())->post(route('admin.vehicles.store'), $this->newVehicle(['slug' => 'bmw-m2-coupe']));
        $this->assertDatabaseHas('vehicles', ['slug' => 'bmw-m2-coupe']);

        // M4 CSL already exists: its generated slug "bmw-m4-csl" is taken.
        $this->actingAs($this->admin())->post(route('admin.vehicles.store'), $this->newVehicle(['model' => 'M4 CSL']))
            ->assertSessionHasErrors(['slug' => 'A vehicle with this slug already exists. Change the model name or enter a different slug.']);
    }

    public function test_validation_rejects_missing_and_invalid_values(): void
    {
        $empty = array_fill_keys([...self::FIELDS, 'manufacturer_id', 'category_id'], '');

        $this->actingAs($this->admin())->from(route('admin.vehicles.create'))
            ->post(route('admin.vehicles.store'), $empty)
            ->assertRedirect(route('admin.vehicles.create'))
            ->assertSessionHasErrors([...self::FIELDS, 'manufacturer_id', 'category_id']);

        $this->actingAs($this->admin())
            ->post(route('admin.vehicles.store'), $this->newVehicle([
                'manufacturer_id' => 9999, 'category_id' => 9999, 'tone' => 'pastel', 'power_hp' => 'lots',
                'design_text' => str_repeat('x', 1001),
            ]))
            ->assertSessionHasErrors(['manufacturer_id', 'category_id', 'tone' => 'Choose one of the listed tones.', 'power_hp', 'design_text']);

        $this->assertSame(33, Vehicle::count());
    }

    public function test_the_power_text_must_match_the_horsepower_number(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.vehicles.store'), $this->newVehicle(['power' => '500 HP', 'power_hp' => 473]))
            ->assertSessionHasErrors(['power' => 'The power text and the horsepower number must match, e.g. “671 HP” and 671.']);
    }

    public function test_a_dash_is_accepted_for_unknown_acceleration_and_torque(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.vehicles.store'), $this->newVehicle(['acceleration' => '—', 'torque' => '—']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('vehicles', ['slug' => 'bmw-m2', 'acceleration' => '—', 'torque' => '—']);
    }

    public function test_every_existing_vehicle_can_be_saved_unchanged(): void
    {
        foreach (Vehicle::all() as $vehicle) {
            $before = $vehicle->getAttributes();

            $this->actingAs($this->admin())
                ->put(route('admin.vehicles.update', $vehicle), $this->formFor($vehicle))
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('admin.vehicles.show', $vehicle));

            $after = $vehicle->fresh()->getAttributes();
            unset($before['updated_at'], $after['updated_at']);
            $this->assertEquals($before, $after, "{$vehicle->slug} changed after saving it unchanged");
        }
    }

    public function test_a_vehicle_can_be_edited_and_the_public_page_follows(): void
    {
        $db12 = Vehicle::where('slug', 'aston-martin-db12')->firstOrFail();

        $this->actingAs($this->admin())->get(route('admin.vehicles.edit', $db12))
            ->assertOk()
            ->assertSee('name="_method" value="PUT"', false)
            ->assertSee('value="The grand tourer, made super."', false)
            ->assertDontSee('name="slug"', false); // locked: shown, not editable

        $this->actingAs($this->admin())
            ->put(route('admin.vehicles.update', $db12), $this->formFor($db12, ['headline' => 'An edited headline.', 'top_speed' => '203 MPH']))
            ->assertRedirect(route('admin.vehicles.show', $db12))
            ->assertSessionHas('status', 'Changes saved.');

        $this->get(route('vehicles.show', 'aston-martin-db12'))->assertSee('An edited headline.')->assertSee('203 MPH');
    }

    public function test_the_manufacturer_and_category_can_be_changed(): void
    {
        $vehicle = Vehicle::where('slug', 'aston-martin-vantage')->firstOrFail();
        $sports = Category::where('slug', 'sports')->firstOrFail();

        $this->actingAs($this->admin())->put(route('admin.vehicles.update', $vehicle), $this->formFor($vehicle, ['category_id' => $sports->id]));

        $this->assertTrue($vehicle->fresh()->category->is($sports));
        $this->get(route('categories.show', 'sports'))->assertSee('Vantage');
    }

    public function test_the_slug_and_the_3d_flag_cannot_be_changed_through_the_form(): void
    {
        $db12 = Vehicle::where('slug', 'aston-martin-db12')->firstOrFail();

        $this->actingAs($this->admin())->put(route('admin.vehicles.update', $db12), $this->formFor($db12, [
            'slug' => 'something-else', 'has_3d_experience' => '1', 'id' => 999,
        ]))->assertSessionHasNoErrors();

        $db12->refresh();
        $this->assertSame('aston-martin-db12', $db12->slug);
        $this->assertFalse($db12->has_3d_experience);

        $this->actingAs($this->admin())->post(route('admin.vehicles.store'), $this->newVehicle(['has_3d_experience' => '1']));
        $this->assertFalse(Vehicle::where('slug', 'bmw-m2')->first()->has_3d_experience);
    }

    public function test_a_vehicle_is_deleted_with_its_photograph_records(): void
    {
        $vehicle = Vehicle::where('slug', 'bmw-m5')->firstOrFail();
        $this->assertGreaterThan(0, $vehicle->images()->count());

        $this->actingAs($this->admin())->delete(route('admin.vehicles.destroy', $vehicle))
            ->assertRedirect(route('admin.vehicles.index'))
            ->assertSessionHas('status', 'Vehicle “BMW M5” deleted.');

        $this->assertModelMissing($vehicle);
        $this->assertSame(0, VehicleImage::where('vehicle_id', $vehicle->id)->count()); // cascade
        $this->assertSame(32, Vehicle::count());
        $this->get(route('vehicles.show', 'bmw-m5'))->assertNotFound()->assertSee('Unknown');

        // The committed photograph files are untouched.
        foreach (['exterior-01.jpg'] as $file) {
            $this->assertFileExists(public_path("images/vehicles/bmw-m5/{$file}"));
        }
    }

    public function test_the_jesko_cannot_be_deleted(): void
    {
        $jesko = Vehicle::where('slug', 'koenigsegg-jesko')->firstOrFail();

        $this->actingAs($this->admin())->get(route('admin.vehicles.show', $jesko))
            ->assertSee('Protected')
            ->assertDontSee('action="'.route('admin.vehicles.destroy', $jesko).'"', false);

        $this->actingAs($this->admin())->from(route('admin.vehicles.show', $jesko))
            ->delete(route('admin.vehicles.destroy', $jesko))
            ->assertRedirect(route('admin.vehicles.show', $jesko))
            ->assertSessionHas('error', '“Koenigsegg Jesko” has a dedicated 3D experience and cannot be deleted.');

        $this->assertModelExists($jesko);
        $this->assertSame(1, VehicleExperience::count());
        $this->get(route('vehicles.show', 'koenigsegg-jesko'))->assertOk()->assertSee('Jesko eight-scene scroll study');
    }

    public function test_deleting_a_related_vehicle_leaves_the_jesko_page_working(): void
    {
        $this->actingAs($this->admin())->delete(route('admin.vehicles.destroy', 'koenigsegg-regera'));

        $this->get(route('vehicles.show', 'koenigsegg-jesko'))
            ->assertOk()
            ->assertSee('Gemera')
            ->assertDontSee('href="'.route('vehicles.show', 'koenigsegg-regera').'"', false);
    }

    public function test_changes_are_recorded_in_the_activity_log(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('admin.vehicles.store'), $this->newVehicle());
        $m2 = Vehicle::where('slug', 'bmw-m2')->firstOrFail();
        $this->actingAs($admin)->put(route('admin.vehicles.update', $m2), $this->formFor($m2, ['model' => 'M2 CS']));
        $this->actingAs($admin)->delete(route('admin.vehicles.destroy', $m2));
        $this->actingAs($admin)->delete(route('admin.vehicles.destroy', 'koenigsegg-jesko')); // refused: not logged

        $this->assertSame(
            [['created', 'BMW M2'], ['updated', 'BMW M2 CS'], ['deleted', 'BMW M2 CS']],
            AdminActivity::orderBy('id')->get()->map(fn ($entry) => [$entry->action, $entry->subject_label])->all(),
        );
        $this->assertSame(['vehicle'], AdminActivity::distinct()->pluck('subject_type')->all());
    }
}
