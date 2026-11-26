<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The racing-helmet account menu in the public site header
 * (resources/views/components/site/account-menu.blade.php).
 */
class AccountMenuTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function admin(): User
    {
        return User::where('email', config('admin.email'))->firstOrFail();
    }

    public function test_visitors_get_a_helmet_link_to_the_sign_in_page(): void
    {
        $this->get(route('home'))->assertOk()
            ->assertSee('<a href="'.route('login').'" class="icon-button" aria-label="Sign in" title="Sign in">', false)
            ->assertSee('class="helmet-icon"', false)
            ->assertDontSee('data-account-menu', false)
            ->assertDontSee('Signed in as');
    }

    public function test_administrators_see_their_name_role_and_sign_out(): void
    {
        $this->actingAs($this->admin())->get(route('vehicles.index'))->assertOk()
            ->assertSee('data-account-menu', false)
            ->assertSee('aria-expanded="false"', false)
            ->assertSee('aria-label="Account: Test Administrator"', false)
            ->assertSeeInOrder(['Signed in as', 'Test Administrator', 'Administrator', 'Sign out'])
            ->assertSee('action="'.route('logout').'"', false); // the one sign-out
    }

    public function test_normal_users_see_their_name_and_the_user_role(): void
    {
        $user = User::factory()->create(['name' => 'Jamie Driver', 'is_admin' => false]);

        $html = $this->actingAs($user)->get(route('home'))->assertOk()
            ->assertSeeInOrder(['Signed in as', 'Jamie Driver', 'User', 'Sign out'])
            ->assertSee('action="'.route('logout').'"', false) // the same sign-out as administrators
            ->getContent();

        $this->assertStringNotContainsString('>Administrator<', preg_replace('/\s+/', '', $html) ?? '');
    }

    public function test_signing_out_from_the_menu_uses_the_existing_route(): void
    {
        $this->actingAs($this->admin())->post(route('logout'))->assertRedirect(route('home'));
        $this->assertGuest();
        $this->get(route('home'))->assertSee('aria-label="Sign in"', false);
    }

    public function test_the_menu_appears_on_every_public_page_without_changing_the_navigation(): void
    {
        foreach ([route('home'), route('vehicles.index'), route('vehicles.show', 'aston-martin-db12'), route('manufacturers.show', 'porsche'), route('categories.show', 'luxury')] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('class="helmet-icon"', false)
                ->assertSee('aria-label="Search the collection"', false)
                ->assertSeeInOrder(['Home', 'Categories', 'Manufacturers', 'Compare', 'About Us']);
        }
    }
}
