<?php

use App\Http\Middleware\EnsureUserIsAdmin;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;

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

        // Check "is this an administrator?" BEFORE Laravel looks up the
        // {category}/{manufacturer} in the URL (route model binding). A
        // non-administrator then always gets 403, and can never find out
        // from a 404 which slugs exist.
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: EnsureUserIsAdmin::class,
        );

        // Where Laravel's "auth" middleware sends a visitor who is not signed in:
        // the one sign-in page, used by administrators and website users alike.
        $middleware->redirectGuestsTo(fn () => route('login'));

        // Where Laravel's "guest" middleware sends someone who IS signed in and
        // opens a sign-in or sign-up page again: an administrator to the
        // dashboard (as before), a website user to the homepage.
        $middleware->redirectUsersTo(fn (Illuminate\Http\Request $request) => $request->user()?->is_admin
            ? route('admin.dashboard')
            : route('home'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
