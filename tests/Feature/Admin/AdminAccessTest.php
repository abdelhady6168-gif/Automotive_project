<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Who may open the Admin Panel ("auth" + "admin" middleware,
 * App\Http\Middleware\EnsureUserIsAdmin).
 */
class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    /** Every admin route: since sign-in moved to /login, none is excluded. */
    private function protectedAdminRoutes(): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RouteDefinition $route) => str_starts_with((string) $route->getName(), 'admin.'))
            ->values()
            ->all();
    }

    public function test_the_only_unprotected_admin_address_is_the_former_login(): void
    {
        // Every /admin URL is a protected "admin." route, except the former
        // sign-in address (GET redirects to /login, POST answers 404).
        $unprotected = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RouteDefinition $route) => str_starts_with($route->uri(), 'admin'))
            ->reject(fn (RouteDefinition $route) => str_starts_with((string) $route->getName(), 'admin.'))
            ->map(fn (RouteDefinition $route) => $route->methods()[0].' '.$route->uri())
            ->sort()->values()->all();

        $this->assertSame(['GET admin/login', 'POST admin/login'], $unprotected);
    }

    public function test_every_admin_route_requires_authentication_and_the_admin_middleware(): void
    {
        $routes = $this->protectedAdminRoutes();
        $this->assertNotEmpty($routes);

        foreach ($routes as $route) {
            $middleware = $route->gatherMiddleware();
            $this->assertContains('auth', $middleware, "{$route->getName()} must use auth");
            $this->assertContains('admin', $middleware, "{$route->getName()} must use admin");
            $this->assertStringStartsWith('admin', $route->uri());
        }
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        foreach ($this->protectedAdminRoutes() as $route) {
            $method = $route->methods()[0];
            $this->call($method, '/'.$route->uri())->assertRedirect(route('login'));
        }
    }

    public function test_a_signed_in_normal_user_gets_403_everywhere_in_the_admin_panel(): void
    {
        $visitor = User::factory()->create();
        $this->assertFalse($visitor->fresh()->is_admin); // the column's default

        foreach ($this->protectedAdminRoutes() as $route) {
            $this->actingAs($visitor)
                ->call($route->methods()[0], '/'.$route->uri())
                ->assertForbidden();
        }

        $this->actingAs($visitor)->get('/admin')
            ->assertForbidden()
            ->assertSee('Restricted area.');
    }

    public function test_the_administrator_can_open_the_dashboard(): void
    {
        $admin = User::where('email', config('admin.email'))->firstOrFail();

        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('Dashboard.');
    }

    public function test_is_admin_cannot_be_set_through_mass_assignment(): void
    {
        $user = User::create([
            'name' => 'Visitor', 'email' => 'visitor@automotive.test', 'password' => 'a-visitor-password',
            'is_admin' => true, // ignored: not in User::$fillable
        ]);

        $this->assertFalse($user->fresh()->is_admin);
    }

    public function test_the_public_website_is_still_open_to_guests(): void
    {
        foreach (['/', '/categories/luxury', '/vehicles', '/vehicles/aston-martin-db12', '/manufacturers/porsche', '/vehicles/koenigsegg-jesko'] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertDontSee('admin.css')   // public pages never load the admin assets
                ->assertDontSee('/admin');     // nor link to the Admin Panel (the helmet links to the public /login)
        }
    }
}
