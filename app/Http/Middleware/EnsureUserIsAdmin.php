<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets only administrators through (alias "admin", see bootstrap/app.php).
 *
 * It runs after Laravel's own "auth" middleware, which has already sent
 * guests to the login page. So here there is always a signed-in user; the
 * only question is whether that user is an administrator.
 */
class EnsureUserIsAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        // A signed-in user who is not an administrator (a future visitor
        // account) gets "403 Forbidden": known, but not allowed in.
        abort_unless($request->user()?->is_admin, 403);

        // The demonstration administrator may look at everything but change
        // nothing: every POST, PUT, PATCH and DELETE is refused before any
        // controller (or route model binding) runs.
        if ($request->user()->isDemo() && ! $request->isMethodSafe()) {
            $message = 'This is a read-only demonstration account: changes are disabled.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 403)
                : redirect()->back(fallback: route('admin.dashboard'))->with('error', $message);
        }

        // Allowed: hand the request on to the next middleware / the controller.
        return $next($request);
    }
}
