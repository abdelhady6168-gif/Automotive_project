<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/**
 * Creates (or updates) the main administrator from config/admin.php, whose
 * values come from ADMIN_NAME, ADMIN_EMAIL and ADMIN_PASSWORD in .env.
 *
 * Run it on its own, without touching any other data:
 *
 *     php artisan db:seed --class=AdminUserSeeder
 *
 * Running it again with the same ADMIN_EMAIL updates that account (for
 * example, to change the password). The password is never printed.
 */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $settings = config('admin');

        // Fail clearly instead of creating an account with missing details.
        $missing = collect(['name' => 'ADMIN_NAME', 'email' => 'ADMIN_EMAIL', 'password' => 'ADMIN_PASSWORD'])
            ->filter(fn (string $variable, string $key) => blank($settings[$key] ?? null))
            ->values();

        if ($missing->isNotEmpty()) {
            throw new RuntimeException(
                'Cannot create the administrator: set '.$missing->join(', ', ' and ').' in your .env file.'
            );
        }

        $validator = Validator::make($settings, [
            'email' => ['email'],
            'password' => ['min:12'],
        ]);
        if ($validator->fails()) {
            throw new RuntimeException(
                'Cannot create the administrator: ADMIN_EMAIL must be a valid address and ADMIN_PASSWORD at least 12 characters.'
            );
        }

        // "Update or create" by email, written out step by step because
        // is_admin is not mass assignable (see User::$fillable).
        $admin = User::firstOrNew(['email' => $settings['email']]);
        $admin->name = $settings['name'];
        $admin->password = $settings['password']; // hashed by the 'hashed' cast in User::casts()
        $admin->is_admin = true;
        $admin->save();

        $this->command?->info("Administrator ready: {$admin->email}");
    }
}
