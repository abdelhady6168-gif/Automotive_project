<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Creates the read-only demonstration administrator for employers and
 * recruiters (config/admin.php: demo_email, demo_name):
 *
 *     php artisan admin:demo-account                    create it (once)
 *     php artisan admin:demo-account --reset-password   give it a new password
 *
 * The password is generated here, shown ONCE in the terminal and stored only
 * as a bcrypt hash (the User model's 'hashed' cast). It is never written to a
 * file, the log or the repository. Running the command again changes nothing
 * unless --reset-password is given.
 *
 * The account can open every Admin Panel page but cannot change anything:
 * EnsureUserIsAdmin refuses all its POST/PUT/PATCH/DELETE requests.
 */
class CreateDemoAdmin extends Command
{
    protected $signature = 'admin:demo-account {--reset-password : Generate a new password for the existing demo account}';

    protected $description = 'Create the read-only employer demo administrator (password shown once)';

    public function handle(): int
    {
        $email = (string) config('admin.demo_email');
        $name = (string) config('admin.demo_name');

        if (Validator::make(['email' => $email], ['email' => ['required', 'email']])->fails()) {
            $this->error('DEMO_ADMIN_EMAIL is not a valid email address.');

            return self::FAILURE;
        }

        // Never touch the main administrator from .env.
        if (strcasecmp($email, (string) config('admin.email')) === 0) {
            $this->error('The demo email must differ from ADMIN_EMAIL: the main administrator is never changed by this command.');

            return self::FAILURE;
        }

        $user = User::whereRaw('lower(email) = ?', [Str::lower($email)])->first();

        // An existing website account with this address (for example someone
        // who registered it) is never promoted: that person knows its password.
        if ($user && ! $user->is_admin) {
            $this->error("An ordinary account already uses {$email}. It was not changed or promoted; choose another DEMO_ADMIN_EMAIL.");

            return self::FAILURE;
        }

        if ($user && ! $this->option('reset-password')) {
            $this->info("The demo account {$user->email} already exists. Nothing was changed.");
            $this->line('To issue a new password, run: php artisan admin:demo-account --reset-password');

            return self::SUCCESS;
        }

        $password = Str::password(20, symbols: false); // letters and numbers: easy to share, ~119 bits

        if (! $user) {
            $user = new User(['name' => $name, 'email' => $email]);
            $user->is_admin = true; // not mass assignable, set explicitly
        }
        $user->password = $password; // hashed by the model's 'hashed' cast
        $user->save();

        $this->info(($user->wasRecentlyCreated ? 'Created' : 'Reset the password of')." the read-only demo administrator: {$user->email}");
        $this->newLine();
        $this->line("  Password: {$password}");
        $this->newLine();
        $this->warn('This password is shown only once and is not stored anywhere. Keep it in a password manager.');

        return self::SUCCESS;
    }
}
