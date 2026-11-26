<?php

namespace Tests\Feature\Admin;

use App\Models\AdminActivity;
use App\Models\Category;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The read-only employer demo administrator: php artisan admin:demo-account
 * (App\Console\Commands\CreateDemoAdmin) and its restriction in
 * App\Http\Middleware\EnsureUserIsAdmin.
 */
class DemoAccountTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private const EMAIL = 'employer-demo@yourdomain.com';

    /** Runs the command and returns [exit code, the password it printed or null, the output]. */
    private function createDemo(array $options = []): array
    {
        $code = Artisan::call('admin:demo-account', $options);
        $output = Artisan::output();
        preg_match('/Password: (\S+)/', $output, $match);

        return [$code, $match[1] ?? null, $output];
    }

    private function demo(): User
    {
        return User::where('email', self::EMAIL)->sole();
    }

    private function mainAdmin(): User
    {
        return User::where('email', config('admin.email'))->sole();
    }

    // ------------------------------------------------------------ the command

    public function test_the_command_creates_an_administrator_with_a_generated_hashed_password(): void
    {
        [$code, $password] = $this->createDemo();

        $this->assertSame(0, $code);
        $this->assertNotNull($password);
        $this->assertSame(20, strlen($password));

        $demo = $this->demo();
        $this->assertTrue($demo->is_admin);
        $this->assertTrue($demo->isDemo());
        $this->assertSame('Employer Demo', $demo->name);
        $this->assertNotSame($password, $demo->password);        // never stored in plain text
        $this->assertStringStartsWith('$2y$', $demo->password);  // bcrypt
        $this->assertTrue(Hash::check($password, $demo->password));
    }

    public function test_each_run_generates_a_different_password(): void
    {
        [, $first] = $this->createDemo();
        [, $second] = $this->createDemo(['--reset-password' => true]);

        $this->assertNotSame($first, $second);
        $this->assertFalse(Hash::check($first, $this->demo()->password));
        $this->assertTrue(Hash::check($second, $this->demo()->password));
    }

    public function test_running_it_again_creates_no_duplicate_and_keeps_the_password(): void
    {
        [, $password] = $this->createDemo();
        $hash = $this->demo()->password;

        [$code, $printed, $output] = $this->createDemo();

        $this->assertSame(0, $code);
        $this->assertNull($printed); // no new password shown
        $this->assertStringContainsString('already exists. Nothing was changed.', $output);
        $this->assertSame(1, User::whereRaw('lower(email) = ?', [self::EMAIL])->count());
        $this->assertSame($hash, $this->demo()->password);
        $this->assertTrue(Hash::check($password, $this->demo()->password));
    }

    public function test_the_main_administrator_is_never_changed(): void
    {
        $before = $this->mainAdmin()->only(['id', 'name', 'email', 'password', 'is_admin']);

        $this->createDemo();
        $this->createDemo(['--reset-password' => true]);

        $this->assertSame($before, $this->mainAdmin()->only(['id', 'name', 'email', 'password', 'is_admin']));
        $this->assertFalse($this->mainAdmin()->isDemo());

        // And the command refuses to run when the demo email IS the main administrator's.
        config(['admin.demo_email' => strtoupper(config('admin.email'))]);
        [$code, $password] = $this->createDemo(['--reset-password' => true]);
        $this->assertSame(1, $code);
        $this->assertNull($password);
        $this->assertSame($before, $this->mainAdmin()->only(['id', 'name', 'email', 'password', 'is_admin']));
    }

    public function test_an_ordinary_account_with_the_demo_email_is_never_promoted(): void
    {
        $visitor = User::factory()->create(['email' => 'Employer-Demo@YourDomain.com', 'password' => 'visitor-pass-1', 'is_admin' => false]);

        [$code, $password] = $this->createDemo(['--reset-password' => true]);

        $this->assertSame(1, $code);
        $this->assertNull($password);
        $visitor->refresh();
        $this->assertFalse($visitor->is_admin);
        $this->assertTrue(Hash::check('visitor-pass-1', $visitor->password));
        $this->assertSame(0, User::where('is_admin', true)->whereRaw('lower(email) = ?', [self::EMAIL])->count());
    }

    public function test_the_password_never_reaches_the_log(): void
    {
        $log = storage_path('logs/laravel.log');
        $before = is_file($log) ? filesize($log) : 0;

        [, $password] = $this->createDemo();

        $after = is_file($log) ? (string) file_get_contents($log, offset: $before) : '';
        $this->assertStringNotContainsString($password, $after);
    }

    // -------------------------------------------------------- signing in

    public function test_the_employer_signs_in_at_login_and_reaches_the_dashboard(): void
    {
        [, $password] = $this->createDemo();

        $this->post(route('login.store'), ['email' => self::EMAIL, 'password' => $password])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($this->demo());

        $this->get(route('admin.dashboard'))->assertOk()->assertSee('Employer Demo');
    }

    // ------------------------------------------------- read-only access

    public function test_the_demo_account_can_open_every_admin_page(): void
    {
        $this->createDemo();
        $this->actingAs($this->demo());

        foreach ([
            route('admin.dashboard'), route('admin.vehicles.index'), route('admin.vehicles.show', 'aston-martin-db12'),
            route('admin.vehicles.create'), route('admin.vehicles.edit', 'aston-martin-db12'),
            route('admin.categories.index'), route('admin.manufacturers.index'), route('admin.models.index'),
            route('admin.models.show', 'aston-martin-db12'), route('admin.models.status', 'aston-martin-db12'),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_every_change_is_refused_and_nothing_is_changed(): void
    {
        $this->createDemo();
        $categories = Category::count();
        $vehicles = Vehicle::count();
        $activity = AdminActivity::count();

        // Every admin route that changes something, called by the demo account.
        $changing = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RouteDefinition $route) => str_starts_with((string) $route->getName(), 'admin.'))
            ->reject(fn (RouteDefinition $route) => in_array($route->methods()[0], ['GET', 'HEAD'], true));
        $this->assertGreaterThan(20, $changing->count());

        foreach ($changing as $route) {
            $uri = '/'.preg_replace('/\{[^}]+\}/', 'x', $route->uri());
            $this->actingAs($this->demo())
                ->from(route('admin.categories.index'))
                ->call($route->methods()[0], $uri, ['name' => 'Demo change'])
                ->assertRedirect(route('admin.categories.index'))
                ->assertSessionHas('error', 'This is a read-only demonstration account: changes are disabled.');
        }

        // Real targets too: deleting a vehicle, creating a category.
        $this->actingAs($this->demo())->delete(route('admin.vehicles.destroy', 'bmw-m5'))->assertRedirect();
        $this->actingAs($this->demo())->post(route('admin.categories.store'), ['name' => 'Demo', 'slug' => 'demo'])->assertRedirect();

        $this->assertSame($categories, Category::count());
        $this->assertSame($vehicles, Vehicle::count());
        $this->assertTrue(Vehicle::where('slug', 'bmw-m5')->exists());
        $this->assertSame($activity, AdminActivity::count()); // nothing was recorded as done
    }

    public function test_the_refusal_is_shown_on_the_page(): void
    {
        $this->createDemo();

        $this->actingAs($this->demo())->from(route('admin.vehicles.show', 'bmw-m5'))
            ->delete(route('admin.vehicles.destroy', 'bmw-m5'))
            ->assertRedirect(route('admin.vehicles.show', 'bmw-m5'));

        $this->get(route('admin.vehicles.show', 'bmw-m5'))
            ->assertOk()
            ->assertSee('This is a read-only demonstration account: changes are disabled.');
    }

    public function test_background_requests_get_a_json_403(): void
    {
        $this->createDemo();

        $this->actingAs($this->demo())
            ->postJson(route('admin.models.upload', 'aston-martin-db12'))
            ->assertForbidden()
            ->assertJson(['message' => 'This is a read-only demonstration account: changes are disabled.']);
    }

    public function test_the_demo_account_can_still_sign_out(): void
    {
        $this->createDemo();

        $this->actingAs($this->demo())->post(route('logout'))->assertRedirect(route('home'));
        $this->assertGuest();
    }

    public function test_the_main_administrator_keeps_full_rights(): void
    {
        $this->createDemo();

        // The same change that the demo account is refused (see above) works for the real administrator.
        $this->actingAs($this->mainAdmin())
            ->delete(route('admin.vehicles.destroy', 'bmw-m5'))
            ->assertRedirect(route('admin.vehicles.index'))
            ->assertSessionMissing('error');
        $this->assertFalse(Vehicle::where('slug', 'bmw-m5')->exists());
    }

    public function test_nobody_can_become_the_demo_administrator_by_registering(): void
    {
        // Registering the demo address (before or after the command) never gives admin rights.
        $this->post(route('register.store'), [
            'name' => 'Imposter', 'email' => self::EMAIL, 'is_admin' => '1',
            'password' => 'Imposter-pass1', 'password_confirmation' => 'Imposter-pass1',
        ]);
        $this->assertFalse(User::where('email', self::EMAIL)->sole()->is_admin);
        $this->get(route('admin.dashboard'))->assertForbidden();

        $this->post(route('logout'));
        [$code] = $this->createDemo();
        $this->assertSame(1, $code); // the command refuses to promote it
        $this->assertFalse(User::where('email', self::EMAIL)->sole()->is_admin);
    }
}
