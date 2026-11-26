<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Public sign-up:
 *
 *   GET  /register  create()  the form
 *   POST /register  store()   create the account and sign the visitor in
 *
 * New accounts are ALWAYS normal users. is_admin is not in User::$fillable,
 * so form input can never set it, and it is set to false explicitly below as
 * well. The only administrator is created by AdminUserSeeder.
 */
class RegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        // Only the three validated fields are used; anything else in the
        // request (for example is_admin=1) never reaches the model.
        $user = new User([
            'name' => $request->validated('name'),
            'email' => $request->validated('email'),
            'password' => $request->validated('password'), // hashed by the model's 'hashed' cast
        ]);
        $user->is_admin = false; // a normal user, always
        $user->save();

        // Sign the new user in, with a fresh session ID (session fixation protection).
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('home');
    }
}
