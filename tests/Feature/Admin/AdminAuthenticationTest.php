<?php

namespace Tests\Feature\Admin;

use App\Models\AdminActivity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Administrators sign in and out through the ONE sign-in for everyone
 * (/login, /logout: App\Http\Controllers\Auth\UserLoginController).
 * The administrator comes from AdminUserSeeder with the throwaway test
 * credentials in phpunit.xml, never from the real .env.
 */
class AdminAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private const PASSWORD = 'test-password-for-phpunit'; // phpunit.xml ADMIN_PASSWORD

    private function admin(): User
    {
        return User::where('email', config('admin.email'))->firstOrFail();
    }

    private function signIn(array $overrides = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('login.store'), [
            'email' => config('admin.email'),
            'password' => self::PASSWORD,
            ...$overrides,
        ]);
    }

    public function test_the_login_page_is_shown_to_guests(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Sign in.')
            ->assertSee('name="_token"', false)           // CSRF token in the form
            ->assertSee('action="'.route('login.store').'"', false)
            ->assertSee('autocomplete="current-password"', false)
            ->assertDontSee('aria-label="Primary"', false); // not the public header
    }

    public function test_the_administrator_can_sign_in_and_is_sent_to_the_admin_panel(): void
    {
        $this->signIn()->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($this->admin());
        $this->get(route('admin.dashboard'))->assertOk();
    }

    public function test_the_administrator_returns_to_the_admin_page_they_asked_for(): void
    {
        $this->get(route('admin.vehicles.index'))->assertRedirect(route('login'));

        $this->signIn()->assertRedirect(route('admin.vehicles.index'));
    }

    public function test_the_email_address_is_matched_whatever_its_letter_case(): void
    {
        // The stored address keeps its capitals (as an administrator's from .env may).
        $admin = $this->admin();
        $admin->email = 'Main.Admin@Automotive.test';
        $admin->save();

        foreach (['Main.Admin@Automotive.test', 'main.admin@automotive.test', 'MAIN.ADMIN@AUTOMOTIVE.TEST'] as $typed) {
            $this->signIn(['email' => $typed])->assertRedirect(route('admin.dashboard'));
            $this->assertAuthenticatedAs($admin);
            $this->post(route('logout'));
            $this->assertGuest();
        }

        $this->signIn(['email' => 'main.admin@automotive.test', 'password' => 'not-the-password'])
            ->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);
        $this->assertGuest();
    }

    public function test_signing_in_regenerates_the_session_id(): void
    {
        $this->startSession();
        $before = session()->getId();

        $this->signIn();

        $this->assertNotSame($before, session()->getId());
    }

    public function test_a_wrong_password_is_rejected_with_a_generic_message(): void
    {
        $this->from('/login')->signIn(['password' => 'not-the-password'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'These credentials do not match our records.'])
            ->assertSessionHasInput('email', config('admin.email'))
            ->assertSessionMissing('_old_input.password'); // the password is never sent back

        $this->assertGuest();
    }

    public function test_an_unknown_email_gets_the_same_message(): void
    {
        $this->signIn(['email' => 'nobody@automotive.test'])
            ->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);
        $this->assertGuest();
    }

    public function test_a_normal_user_signs_in_to_the_website_but_never_the_admin_panel(): void
    {
        $user = User::factory()->create(['password' => 'a-visitor-password', 'is_admin' => false]);

        // A remembered /admin address must not send a normal user to a 403 page.
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));

        $this->signIn(['email' => $user->email, 'password' => 'a-visitor-password'])
            ->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($user);
        $this->assertFalse($user->fresh()->is_admin);

        $this->get(route('admin.dashboard'))->assertForbidden();
        $this->get(route('admin.vehicles.index'))->assertForbidden();
        $this->post(route('admin.categories.store'), [])->assertForbidden();
    }

    public function test_invalid_input_is_validated(): void
    {
        $this->post(route('login.store'), ['email' => 'not-an-email', 'password' => ''])
            ->assertSessionHasErrors(['email', 'password']);
        $this->assertGuest();
    }

    public function test_five_failed_attempts_lock_the_form_for_a_minute(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->signIn(['password' => 'wrong-'.$i])->assertSessionHasErrors('email');
        }

        // The sixth attempt is refused even with the correct password.
        $response = $this->signIn();
        $response->assertSessionHasErrors('email');
        $this->assertStringContainsString('Too many login attempts', session('errors')->first('email'));
        $this->assertGuest();

        // After the minute has passed, the correct password works again.
        $this->travel(61)->seconds();
        $this->signIn()->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticated();
    }

    public function test_the_lock_is_per_email_and_ip_address(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->signIn(['email' => 'someone-else@automotive.test']);
        }

        // Another email address is not affected by those failures.
        $this->signIn()->assertRedirect(route('admin.dashboard'));
    }

    public function test_a_signed_in_administrator_is_sent_from_the_login_page_to_the_dashboard(): void
    {
        $this->actingAs($this->admin())->get('/login')->assertRedirect(route('admin.dashboard'));
    }

    public function test_the_administrator_can_sign_out_and_the_session_is_invalidated(): void
    {
        $this->signIn();
        session()->put('marker', 'from-the-signed-in-session');
        $token = session()->token();

        $this->post(route('logout'))->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertNull(session('marker'));            // the old session's data is gone
        $this->assertNotSame($token, session()->token()); // and the CSRF token is new
        $this->get('/admin')->assertRedirect(route('login'));
    }

    public function test_administrator_sign_in_and_sign_out_are_recorded_but_not_a_normal_users(): void
    {
        $this->signIn();
        $this->post(route('logout'));

        $this->assertSame(
            ['signed in', 'signed out'],
            AdminActivity::where('user_id', $this->admin()->id)->orderBy('id')->pluck('action')->all(),
        );

        $user = User::factory()->create(['password' => 'a-visitor-password', 'is_admin' => false]);
        $this->signIn(['email' => $user->email, 'password' => 'a-visitor-password']);
        $this->post(route('logout'));

        $this->assertSame(0, AdminActivity::where('user_id', $user->id)->count());
    }

    public function test_the_former_admin_login_address_is_not_a_sign_in(): void
    {
        // Only one sign-in exists: the old routes are gone…
        foreach (['admin.login', 'admin.login.store', 'admin.logout'] as $name) {
            $this->assertFalse(Route::has($name), "Route [{$name}] must not exist");
        }

        // …old bookmarks are sent to /login…
        $this->get('/admin/login')->assertRedirect(route('login'));

        // …and it accepts no sign-in attempts, even with the right password.
        $this->post('/admin/login', ['email' => config('admin.email'), 'password' => self::PASSWORD])->assertNotFound();
        $this->assertGuest();
        $this->post('/admin/logout')->assertNotFound();
    }

    public function test_nobody_can_register_as_an_administrator(): void
    {
        // There is still no way to register for the Admin Panel…
        $this->assertFalse(Route::has('admin.register'), 'Route [admin.register] must not exist');
        $this->get('/admin/register')->assertNotFound();
        $this->post('/admin/register')->assertNotFound();

        // …and the public sign-up (website accounts) only ever creates normal
        // users, even when the form is tampered with (see RegistrationTest).
        $this->post('/register', [
            'name' => 'Sneaky', 'email' => 'sneaky@example.com', 'is_admin' => '1',
            'password' => 'Sneaky-pass1', 'password_confirmation' => 'Sneaky-pass1',
        ]);
        $this->assertFalse(\App\Models\User::where('email', 'sneaky@example.com')->sole()->is_admin);
        $this->get(route('admin.dashboard'))->assertForbidden();
    }
}
