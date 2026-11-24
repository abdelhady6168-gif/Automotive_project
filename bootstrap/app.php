<?php

use App\Http\Middleware\EnsureUserIsAdmin;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // "admin" in a route's middleware list runs EnsureUserIsAdmin.
        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
        ]);

        // Where Laravel's "auth" middleware sends a visitor who is not signed in.
        // Only the Admin Panel needs signing in so far (visitor accounts come later).
        $middleware->redirectGuestsTo(fn () => route('admin.login'));

        // Where Laravel's "guest" middleware sends someone who IS signed in and
        // opens the login page again: straight to the dashboard.
        $middleware->redirectUsersTo(fn () => route('admin.dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
