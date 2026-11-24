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
];
