<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminLoginRequest;
use App\Models\User;
use App\Services\ActivityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The ONE sign-in and sign-out for every account, administrators included:
 *
 *   GET  /login   create()   the form
 *   POST /login   store()    check the email and password
 *   POST /logout  destroy()  sign out
 *
 * Signing in gives no extra rights: the Admin Panel still requires is_admin,
 * checked by the "admin" middleware on every /admin route. After signing in,
 * an administrator goes to the Admin Panel and everyone else to the homepage.
 */
class UserLoginController extends Controller
{
    /** Failed attempts allowed per email + IP address… */
    private const MAX_ATTEMPTS = 5;

    /** …within this many seconds. */
    private const DECAY_SECONDS = 60;

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(AdminLoginRequest $request, ActivityLog $activityLog): RedirectResponse // email/password rules
    {
        $throttleKey = 'login|'.Str::transliterate(Str::lower($request->input('email'))).'|'.$request->ip();

        // 1. Too many failed attempts recently? Refuse without checking the password.
        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                'email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($throttleKey)]),
            ]);
        }

        // 2. Check the credentials. Email addresses are matched whatever their
        //    letter case: the account's email is looked up case-insensitively
        //    and Auth::attempt() then checks the password against that exact
        //    stored address (registration keeps addresses unique regardless of case).
        $typed = $request->validated('email');
        $credentials = [
            'email' => User::whereRaw('lower(email) = ?', [Str::lower($typed)])->value('email') ?? $typed,
            'password' => $request->validated('password'),
        ];

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($throttleKey, self::DECAY_SECONDS); // count this failure

            // The same message whether the email is unknown or the password is
            // wrong, so the form never reveals which email addresses exist.
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        // 3. Success: forget the failures, and give the visitor a brand-new
        //    session ID (protects against session fixation).
        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();

        // 4. Administrators: logged, then back to the admin page they asked for
        //    (or the dashboard). Everyone else: the homepage, never a remembered
        //    /admin address they are not allowed to open.
        if ($request->user()->is_admin) {
            $activityLog->record('signed in');

            return redirect()->intended(route('admin.dashboard'));
        }

        $request->session()->forget('url.intended');

        return redirect()->route('home');
    }

    public function destroy(Request $request, ActivityLog $activityLog): RedirectResponse
    {
        if ($request->user()->is_admin) {
            $activityLog->record('signed out'); // while we still know who it is
        }

        Auth::logout();                          // forget the user
        $request->session()->invalidate();       // throw away the whole session
        $request->session()->regenerateToken();  // new CSRF token for the next form

        return redirect()->route('home');
    }
}
