<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Public sign-up (/register) and the public sign-in / sign-out for website
 * accounts (/login, /logout): RegisterController, UserLoginController.
 */
class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true; // includes the test administrator from phpunit.xml

    private const VALID = [
        'name' => 'Jamie Driver',
        'email' => 'jamie@example.com',
        'password' => 'Fast-lap-2026',
        'password_confirmation' => 'Fast-lap-2026',
    ];

    private function register(array $changes = []): TestResponse
    {
        return $this->from(route('register'))->post(route('register.store'), [...self::VALID, ...$changes]);
    }

    private function admin(): User
    {
        return User::where('email', config('admin.email'))->firstOrFail();
    }

    // ---------------------------------------------------------------- the page

    public function test_the_sign_up_page_shows_the_form(): void
    {
        $this->get(route('register'))->assertOk()
            ->assertSee('Sign up.')
            ->assertSee('name="name"', false)
            ->assertSee('name="email"', false)
            ->assertSee('name="password"', false)
            ->assertSee('name="password_confirmation"', false)
            ->assertSee('Create account')
            ->assertSee('href="'.route('login').'"', false)
            ->assertDontSee('is_admin')
            ->assertSee('<title>Create account — Automotive</title>', false);
    }

    // ------------------------------------------------------------ registering

    public function test_a_visitor_can_register_and_is_signed_in_as_a_normal_user(): void
    {
        $this->register()->assertRedirect(route('home'));

        $user = User::where('email', 'jamie@example.com')->sole();
        $this->assertSame('Jamie Driver', $user->name);
        $this->assertFalse($user->is_admin);
        $this->assertAuthenticatedAs($user);

        // The helmet menu shows the new account as a normal user.
        $this->get(route('home'))->assertSeeInOrder(['Signed in as', 'Jamie Driver', 'User']);
    }

    public function test_the_password_is_stored_hashed(): void
    {
        $this->register();

        $stored = User::where('email', 'jamie@example.com')->value('password');
        $this->assertNotSame('Fast-lap-2026', $stored);
        $this->assertStringStartsWith('$2y$', $stored); // bcrypt
        $this->assertTrue(Hash::check('Fast-lap-2026', $stored));
    }

    public function test_registration_can_never_grant_administrator_rights(): void
    {
        $this->register(['is_admin' => '1', 'role' => 'admin', 'is_admin[]' => 'true'])->assertRedirect(route('home'));

        $user = User::where('email', 'jamie@example.com')->sole();
        $this->assertFalse($user->is_admin);
        $this->assertSame(1, User::where('is_admin', true)->count()); // still only the seeded administrator

        // A normal user is refused everywhere in the Admin Panel.
        $this->get(route('admin.dashboard'))->assertForbidden();
        $this->get(route('admin.vehicles.index'))->assertForbidden();
        $this->post(route('admin.categories.store'), [])->assertForbidden();
    }

    public function test_the_email_address_must_be_unique_regardless_of_case(): void
    {
        $this->register();
        $this->post(route('logout'));

        $this->register(['email' => 'JAMIE@example.com'])
            ->assertSessionHasErrors(['email' => 'An account with this email address already exists. Sign in instead.']);
        $this->register(['email' => strtoupper(config('admin.email'))])->assertSessionHasErrors('email');

        $this->assertSame(1, User::where('email', 'jamie@example.com')->count());
        $this->assertSame(2, User::count()); // the administrator and Jamie
    }

    public function test_invalid_email_addresses_are_refused(): void
    {
        foreach (['not-an-email', 'jamie@', '@example.com', 'jamie example@x.com'] as $email) {
            $this->register(['email' => $email])->assertSessionHasErrors('email');
        }
        $this->assertGuest();
        $this->assertSame(1, User::count());
    }

    public function test_every_field_is_required(): void
    {
        $this->from(route('register'))->post(route('register.store'), [])
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors(['name', 'email', 'password']);

        foreach (['name', 'email', 'password'] as $field) {
            $this->register([$field => ''])->assertSessionHasErrors($field);
        }
        $this->register(['name' => '   '])->assertSessionHasErrors('name'); // spaces only
        $this->assertSame(1, User::count());
    }

    public function test_the_passwords_must_match(): void
    {
        $this->register(['password_confirmation' => 'Fast-lap-2027'])
            ->assertSessionHasErrors(['password' => 'The two passwords do not match.']);
        $this->register(['password_confirmation' => ''])->assertSessionHasErrors('password');
        $this->assertSame(1, User::count());
    }

    public function test_weak_passwords_are_refused(): void
    {
        foreach (['Short1', 'alllowercase1', 'ALLUPPERCASE1', 'NoNumbersHere'] as $password) {
            $this->register(['password' => $password, 'password_confirmation' => $password])
                ->assertSessionHasErrors('password');
        }
        $this->assertSame(1, User::count());
    }

    public function test_after_an_error_the_name_and_email_are_kept_but_not_the_passwords(): void
    {
        $this->register(['password_confirmation' => 'different-1A'])->assertSessionHasErrors('password');

        $this->assertSame('Jamie Driver', session()->getOldInput('name'));
        $this->assertSame('jamie@example.com', session()->getOldInput('email'));
        $this->assertNull(session()->getOldInput('password'));
        $this->assertNull(session()->getOldInput('password_confirmation'));

        $this->get(route('register'))
            ->assertSee('value="Jamie Driver"', false)
            ->assertSee('value="jamie@example.com"', false)
            ->assertDontSee('Fast-lap-2026');
    }

    public function test_signed_in_users_are_not_shown_the_sign_up_page_again(): void
    {
        $this->register();
        $this->get(route('register'))->assertRedirect(route('home')); // a normal user goes to the homepage

        $this->post(route('logout'));
        $this->actingAs($this->admin())->get(route('register'))->assertRedirect(route('admin.dashboard')); // as before
    }

    // ------------------------------------------- public sign-in and sign-out

    public function test_a_registered_user_can_sign_out_and_sign_in_again(): void
    {
        $this->register();
        $this->post(route('logout'))->assertRedirect(route('home'));
        $this->assertGuest();

        $this->get(route('login'))->assertOk()->assertSee('href="'.route('register').'"', false);
        $this->post(route('login.store'), ['email' => 'jamie@example.com', 'password' => 'wrong-Password1'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post(route('login.store'), ['email' => 'Jamie@Example.com', 'password' => 'Fast-lap-2026'])
            ->assertRedirect(route('home'));
        $this->assertAuthenticatedAs(User::where('email', 'jamie@example.com')->sole());
    }

    public function test_the_public_sign_in_is_rate_limited(): void
    {
        $this->register();
        $this->post(route('logout'));

        foreach (range(1, 5) as $attempt) {
            $this->post(route('login.store'), ['email' => 'jamie@example.com', 'password' => 'Wrong-pass1']);
        }
        $this->post(route('login.store'), ['email' => 'jamie@example.com', 'password' => 'Fast-lap-2026'])
            ->assertSessionHasErrors('email'); // locked for a minute, even with the right password
        $this->assertGuest();
    }

    // ------------------------------------------- one sign-in for everyone

    public function test_the_one_sign_in_sends_each_account_to_the_right_place(): void
    {
        $this->register();
        $this->post(route('logout'));

        // A registered user: the website, never the Admin Panel.
        $this->post(route('login.store'), ['email' => 'jamie@example.com', 'password' => 'Fast-lap-2026'])
            ->assertRedirect(route('home'));
        $this->get(route('admin.dashboard'))->assertForbidden();
        $this->post(route('logout'))->assertRedirect(route('home'));
        $this->assertGuest();

        // The administrator: the Admin Panel.
        $this->post(route('login.store'), ['email' => config('admin.email'), 'password' => 'test-password-for-phpunit'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($this->admin());
        $this->get(route('admin.dashboard'))->assertOk();

        $this->post(route('logout'))->assertRedirect(route('home'));
        $this->assertGuest();
    }

    public function test_an_email_differing_only_in_letter_case_cannot_be_registered(): void
    {
        // An existing address stored with capitals (as the administrator's from .env may be).
        $admin = $this->admin();
        $admin->email = 'Main.Admin@Automotive.test';
        $admin->save();

        foreach (['main.admin@automotive.test', 'MAIN.ADMIN@automotive.test', 'Main.Admin@Automotive.test'] as $email) {
            $this->register(['email' => $email])
                ->assertSessionHasErrors(['email' => 'An account with this email address already exists. Sign in instead.']);
        }

        $this->assertGuest();
        $this->assertSame(1, User::whereRaw('lower(email) = ?', ['main.admin@automotive.test'])->count());
        $this->assertSame(1, User::count());
    }
}
