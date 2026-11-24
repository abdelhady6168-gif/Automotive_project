<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

/**
 * The main administrator account (database/seeders/AdminUserSeeder.php).
 * These tests set their own throwaway values; they never read the real .env.
 */
class AdminUserSeederTest extends TestCase
{
    use RefreshDatabase;

    private function configure(?string $name, ?string $email, ?string $password): void
    {
        Config::set('admin', ['name' => $name, 'email' => $email, 'password' => $password]);
    }

    public function test_the_test_suite_uses_isolated_credentials(): void
    {
        $this->assertSame('admin@automotive.test', config('admin.email')); // from phpunit.xml
    }

    public function test_it_creates_the_administrator_from_the_configuration(): void
    {
        $this->configure('Seeder Test', 'seeder@automotive.test', 'a-long-test-password');

        $this->seed(AdminUserSeeder::class);

        $admin = User::where('email', 'seeder@automotive.test')->firstOrFail();
        $this->assertSame('Seeder Test', $admin->name);
        $this->assertTrue($admin->is_admin);
        $this->assertNotSame('a-long-test-password', $admin->password);       // stored hashed…
        $this->assertTrue(Hash::check('a-long-test-password', $admin->password)); // …and it matches
    }

    public function test_running_it_again_updates_the_same_account(): void
    {
        $this->configure('First Name', 'seeder@automotive.test', 'a-long-test-password');
        $this->seed(AdminUserSeeder::class);

        $this->configure('Second Name', 'seeder@automotive.test', 'another-long-password');
        $this->seed(AdminUserSeeder::class);

        $this->assertSame(1, User::where('email', 'seeder@automotive.test')->count());
        $admin = User::where('email', 'seeder@automotive.test')->first();
        $this->assertSame('Second Name', $admin->name);
        $this->assertTrue(Hash::check('another-long-password', $admin->password));
    }

    public function test_it_fails_clearly_when_variables_are_missing(): void
    {
        $this->configure('Seeder Test', null, '');
        $usersBefore = User::count();

        try {
            $this->seed(AdminUserSeeder::class);
            $this->fail('The seeder should have stopped.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('ADMIN_EMAIL and ADMIN_PASSWORD', $exception->getMessage());
            $this->assertStringContainsString('.env', $exception->getMessage());
        }

        $this->assertSame($usersBefore, User::count()); // nothing was created
    }

    public function test_it_rejects_an_invalid_email_or_a_short_password(): void
    {
        $usersBefore = User::count();

        foreach ([['not-an-email', 'a-long-test-password'], ['seeder@automotive.test', 'short']] as [$email, $password]) {
            $this->configure('Seeder Test', $email, $password);

            try {
                $this->seed(AdminUserSeeder::class);
                $this->fail('The seeder should have stopped.');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('at least 12 characters', $exception->getMessage());
                $this->assertStringNotContainsString($password, $exception->getMessage()); // never echo the password
            }
        }

        $this->assertSame($usersBefore, User::count()); // nothing was created
    }
}
