<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Signing in and out of the Admin Panel (App\Http\Controllers\Auth\AdminLoginController).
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
        return $this->post(route('admin.login.store'), [
            'email' => config('admin.email'),
            'password' => self::PASSWORD,
            ...$overrides,
        ]);
    }

    public function test_the_login_page_is_shown_to_guests(): void
    {
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('Sign in.')
            ->assertSee('name="_token"', false)           // CSRF token in the form
            ->assertSee('action="'.route('admin.login.store').'"', false)
            ->assertSee('autocomplete="current-password"', false)
            ->assertDontSee('aria-label="Primary"', false); // not the public header
    }

    public function test_the_administrator_can_sign_in(): void
    {
        $this->signIn()->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($this->admin());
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
        $this->from('/admin/login')->signIn(['password' => 'not-the-password'])
            ->assertRedirect('/admin/login')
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

    public function test_a_normal_user_cannot_sign_in_to_the_admin_panel(): void
    {
        $user = User::factory()->create(['password' => 'a-visitor-password']);

        $this->signIn(['email' => $user->email, 'password' => 'a-visitor-password'])
            ->assertSessionHasErrors(['email' => 'These credentials do not match our records.']);
        $this->assertGuest();
    }

    public function test_invalid_input_is_validated(): void
    {
        $this->post(route('admin.login.store'), ['email' => 'not-an-email', 'password' => ''])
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
        $this->actingAs($this->admin())->get('/admin/login')->assertRedirect(route('admin.dashboard'));
    }

    public function test_the_administrator_can_sign_out_and_the_session_is_invalidated(): void
    {
        $this->signIn();
        session()->put('marker', 'from-the-signed-in-session');
        $token = session()->token();

        $this->post(route('admin.logout'))->assertRedirect(route('admin.login'));

        $this->assertGuest();
        $this->assertNull(session('marker'));            // the old session's data is gone
        $this->assertNotSame($token, session()->token()); // and the CSRF token is new
        $this->get('/admin')->assertRedirect(route('admin.login'));
    }

    public function test_there_is_no_registration_route(): void
    {
        foreach (['register', 'admin.register'] as $name) {
            $this->assertFalse(Route::has($name), "Route [{$name}] must not exist");
        }
        $this->get('/register')->assertNotFound();
        $this->post('/register')->assertNotFound();
        $this->get('/admin/register')->assertNotFound();
    }
}
