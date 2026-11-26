<?php

/*
|--------------------------------------------------------------------------
| Main administrator
|--------------------------------------------------------------------------
|
| The account AdminUserSeeder creates. The values come from .env (which is
| never committed), so no credentials are written in the source code:
|
|   ADMIN_NAME="Your Name"
|   ADMIN_EMAIL=you@example.com
|   ADMIN_PASSWORD="a long password"
|
| Code reads config('admin.email'), not env('ADMIN_EMAIL') directly, so the
| values still work when Laravel's configuration is cached.
|
*/

return [
    'name' => env('ADMIN_NAME'),
    'email' => env('ADMIN_EMAIL'),
    'password' => env('ADMIN_PASSWORD'),

    // The read-only demonstration administrator for employers and recruiters,
    // created by: php artisan admin:demo-account (the password is generated
    // then, never stored here). This account can open every Admin Panel page,
    // but EnsureUserIsAdmin refuses every change it tries to make.
    'demo_email' => env('DEMO_ADMIN_EMAIL', 'employer-demo@yourdomain.com'),
    'demo_name' => env('DEMO_ADMIN_NAME', 'Employer Demo'),
];
