<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the sign-in form (/login, for administrators and website users)
 * before UserLoginController::store() runs.
 * If validation fails, Laravel sends the visitor back to the form with the
 * error messages and the email they typed (never the password).
 */
class AdminLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // anyone may try to sign in; the credentials decide
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'remember' => ['nullable', 'boolean'],
        ];
    }
}
