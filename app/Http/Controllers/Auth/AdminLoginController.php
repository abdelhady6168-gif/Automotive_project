<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminLoginRequest;
use App\Services\ActivityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Administrator sign-in and sign-out, written by hand with Laravel's own
 * authentication tools (no starter kit):
 *
 *   GET  /admin/login   create()   the form
 *   POST /admin/login   store()    check the email and password
 *   POST /admin/logout  destroy()  sign out
 *
 * Laravel provides the hard parts: Auth::attempt() compares the password
 * with the stored bcrypt hash, the session remembers who is signed in, and
 * RateLimiter counts failed attempts.
 */
class AdminLoginController extends Controller
{
    /** Failed attempts allowed per email + IP address… */
    private const MAX_ATTEMPTS = 5;

    /** …within this many seconds. */
    private const DECAY_SECONDS = 60;

    public function create(): View
    {
        return view('admin.auth.login');
    }

    public function store(AdminLoginRequest $request, ActivityLog $activityLog): RedirectResponse
    {
        // (The form has already been validated by AdminLoginRequest.)
        $throttleKey = $this->throttleKey($request);

        // 1. Too many failed attempts recently? Refuse without checking the password.
        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                'email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($throttleKey)]),
            ]);
        }

        // 2. Check the credentials. Auth::attempt() finds the user by email,
        //    checks the password against the stored hash and, if both match,
        //    signs the user in. 'is_admin' => true is an extra condition:
        //    a normal user's correct password is still refused here.
        $credentials = [
            'email' => $request->validated('email'),
            'password' => $request->validated('password'),
            'is_admin' => true,
        ];

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($throttleKey, self::DECAY_SECONDS); // count this failure

            // The same message whether the email is unknown, the password is
            // wrong or the account is not an administrator, so the form never
            // reveals which email addresses exist.
            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        // 3. Success: forget the failures, and give the visitor a brand-new
        //    session ID (protects against "session fixation", see below).
        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();

        $activityLog->record('signed in');

        // 4. Back to the admin page they originally asked for, or the dashboard.
        return redirect()->intended(route('admin.dashboard'));
    }

    public function destroy(Request $request, ActivityLog $activityLog): RedirectResponse
    {
        $activityLog->record('signed out'); // while we still know who it is

        Auth::logout();                          // forget the user
        $request->session()->invalidate();       // throw away the whole session
        $request->session()->regenerateToken();  // new CSRF token for the next form

        return redirect()->route('admin.login');
    }

    /**
     * Failed attempts are counted per email address AND IP address, so one
     * person guessing passwords cannot lock out the administrator from
     * another computer, and a typo in the email does not share a counter.
     */
    private function throttleKey(Request $request): string
    {
        return 'admin-login|'.Str::transliterate(Str::lower($request->input('email'))).'|'.$request->ip();
    }
}
