<?php

namespace Tests\Feature\Admin;

use App\Models\AdminActivity;
use App\Models\Manufacturer;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleImage;
use App\Services\ActivityLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

/**
 * The admin dashboard (Admin\DashboardController, resources/views/admin/dashboard.blade.php)
 * and the activity log (App\Services\ActivityLog).
 */
class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function admin(): User
    {
        return User::where('email', config('admin.email'))->firstOrFail();
    }

    private function dashboard(): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->admin())->get(route('admin.dashboard'))->assertOk();
    }

    /** The value shown in the statistics card with this label. */
    private function statistic(string $html, string $label): string
    {
        $this->assertSame(1, preg_match(
            '#<dt class="tech-label text-muted">'.preg_quote($label, '#').'</dt>\s*<dd class="mt-6">\s*<span[^>]*>(\d+)</span>#',
            $html,
            $match,
        ), "statistic [{$label}] not found");

        return $match[1];
    }

    public function test_the_statistics_are_counted_from_the_database(): void
    {
        $html = $this->dashboard()->getContent();

        $this->assertSame('33', $this->statistic($html, 'Vehicles'));
        $this->assertSame('11', $this->statistic($html, 'Manufacturers'));
        $this->assertSame('3', $this->statistic($html, 'Categories'));
        $this->assertSame((string) VehicleImage::count(), $this->statistic($html, 'Photographs'));
        $this->assertSame((string) VehicleImage::where('type', 'interior')->count(), $this->statistic($html, 'Interior photographs'));
        $this->assertSame('1', $this->statistic($html, 'Manufacturer pages'));   // Porsche
        $this->assertSame('1', $this->statistic($html, '3D models available'));  // the Jesko
        $this->assertStringContainsString('of 33 vehicles', $html);
        // Stage 7D: the model workflow, all zero before any model is added.
        $this->assertSame('0', $this->statistic($html, 'Models awaiting approval'));
        $this->assertSame('0', $this->statistic($html, 'Models to optimise'));
        $this->assertSame('0', $this->statistic($html, 'Failed optimisations'));
    }

    public function test_the_statistics_follow_changes_in_the_database(): void
    {
        $vehicle = Vehicle::where('slug', 'bmw-m5')->firstOrFail();
        $images = $vehicle->images()->count();
        $vehicle->delete(); // its photographs go with it (cascade)

        $html = $this->dashboard()->getContent();

        $this->assertSame('32', $this->statistic($html, 'Vehicles'));
        $this->assertSame((string) (139 - $images), $this->statistic($html, 'Photographs'));
    }

    public function test_the_3d_count_uses_the_public_availability_rule(): void
    {
        // Published, but the file does not exist: not counted, exactly as the public page would not load it.
        $vehicle = Vehicle::where('slug', 'bmw-m5')->firstOrFail();
        $model = $vehicle->models()->create([
            'kind' => 'original', 'source' => 'registered', 'path' => 'models/vehicles/missing.glb',
            'original_filename' => 'missing.glb', 'size_bytes' => 1, 'sha256' => str_repeat('0', 64), 'status' => 'approved',
        ]);
        $vehicle->threeDSettings->forceFill(['published_model_id' => $model->id])->save();
        $this->assertSame('1', $this->statistic($this->dashboard()->getContent(), '3D models available'));

        // Switching the Jesko off removes it from the count.
        Config::set('vehicle_3d.experiences.koenigsegg-jesko.enabled', false);
        $this->assertSame('0', $this->statistic($this->dashboard()->getContent(), '3D models available'));
    }

    public function test_a_manufacturer_page_only_counts_when_it_has_content(): void
    {
        Manufacturer::where('slug', 'bentley')->update(['has_page' => true]); // switched on, no content yet

        $this->assertSame('1', $this->statistic($this->dashboard()->getContent(), 'Manufacturer pages'));
    }

    public function test_the_empty_activity_state(): void
    {
        $this->assertSame(0, AdminActivity::count());

        $this->dashboard()
            ->assertSee('Nothing recorded yet.')
            ->assertSee('Sign-ins and every change made in the Admin Panel will be listed here');
    }

    public function test_recorded_activity_is_listed_newest_first(): void
    {
        $this->actingAs($this->admin());
        $log = app(ActivityLog::class);
        $log->record('signed in');
        $this->travel(1)->minutes();
        $log->record('updated', 'vehicle', 'Aston Martin DB12', route('vehicles.show', 'aston-martin-db12'));
        $this->travel(1)->minutes();
        $log->record('deleted', 'vehicle', 'An old vehicle'); // deleted items have no link

        $this->dashboard()
            ->assertDontSee('Nothing recorded yet.')
            ->assertSeeInOrder(['deleted', 'An old vehicle', 'updated', 'Aston Martin DB12', 'signed in'])
            ->assertSee('href="'.route('vehicles.show', 'aston-martin-db12').'"', false)
            ->assertSee('Test Administrator');
    }

    public function test_activity_survives_when_its_user_is_deleted(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        app(ActivityLog::class)->record('updated', 'category', 'Luxury Cars');

        $user->delete();

        $entry = AdminActivity::firstOrFail();
        $this->assertNull($entry->user_id); // nullOnDelete
        $this->dashboard()->assertSee('A deleted account')->assertSee('Luxury Cars');
    }

    public function test_signing_in_and_out_is_recorded(): void
    {
        $this->post(route('login.store'), ['email' => config('admin.email'), 'password' => 'test-password-for-phpunit']);
        $this->post(route('logout'));

        $this->assertSame(['signed in', 'signed out'], AdminActivity::orderBy('id')->pluck('action')->all());
        $this->assertSame([$this->admin()->id], AdminActivity::distinct()->pluck('user_id')->all());
    }

    public function test_quick_actions_contain_no_broken_links(): void
    {
        $html = $this->dashboard()
            ->assertSeeInOrder(['Manage vehicles', 'Manage manufacturers', 'Manage categories', 'Manage 3D models', 'Edit homepage content'])
            ->getContent();

        // Built sections are links (7B: categories and manufacturers, 7C: vehicles)…
        $this->assertStringContainsString('href="'.route('admin.categories.index').'"', $html);
        $this->assertStringContainsString('href="'.route('admin.manufacturers.index').'"', $html);
        $this->assertStringContainsString('href="'.route('admin.vehicles.index').'"', $html);
        // …and 3D models since Stage 7D. The planned one (homepage) is marked as upcoming, not linked.
        $this->assertStringContainsString('href="'.route('admin.models.index').'"', $html);
        $this->assertSame(1, substr_count($html, '>Upcoming</span>'));
        $this->assertSame(1, substr_count($html, '>Soon</span>'));

        // Every link on the dashboard leads to a working page.
        preg_match_all('~href="('.preg_quote(url('/'), '~').'[^"#]*)"~', $html, $matches);
        $this->assertNotEmpty($matches[1]);
        foreach (array_unique($matches[1]) as $url) {
            $this->actingAs($this->admin())->get($url)->assertOk();
        }
    }

    public function test_the_sidebar_shows_the_administrator_and_a_protected_sign_out_form(): void
    {
        $this->dashboard()
            ->assertSee('Signed in as')
            ->assertSee('Test Administrator')
            ->assertSee(config('admin.email'))
            ->assertSee('action="'.route('logout').'"', false)
            ->assertSee('data-confirm="Sign out of the Admin Panel?"', false)
            ->assertSeeInOrder(['href="'.route('admin.dashboard').'"', 'aria-current="page"', 'Dashboard</a>'], false)
            ->assertDontSee('test-password-for-phpunit'); // the password never appears
    }
}
