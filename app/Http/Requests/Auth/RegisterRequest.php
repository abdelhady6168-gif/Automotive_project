<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Validates the public sign-up form before RegisterController::store() runs.
 *
 * Only name, email and password are accepted. There is deliberately no rule
 * (and no field) for a role: whatever else a visitor sends, such as
 * is_admin=1, is simply ignored. RegisterController creates every new
 * account as a normal user.
 *
 * On failure Laravel returns to the form with the messages and the typed
 * name and email; passwords are never sent back (Laravel's default).
 */
class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // any visitor may create an account
    }

    /** Tidy the input first: no stray spaces, and email addresses in lower case. */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'email' => strtolower(trim((string) $this->input('email'))),
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // Unique regardless of letter case: the input is already lower case,
            // and stored addresses (the administrator's comes from .env) may not be.
            'email' => ['required', 'string', 'email:rfc', 'max:255', function (string $attribute, mixed $value, Closure $fail) {
                if (is_string($value) && User::whereRaw('lower(email) = ?', [$value])->exists()) {
                    $fail($this->messages()['email.unique']);
                }
            }],
            // At least 8 characters with upper and lower case letters and a number;
            // "confirmed" requires the matching password_confirmation field.
            'password' => ['required', 'string', 'confirmed', 'max:255', Password::min(8)->mixedCase()->numbers()],
        ];
    }

    public function attributes(): array
    {
        return ['name' => 'full name', 'email' => 'email address'];
    }

    public function messages(): array
    {
        return [
            'email.unique' => 'An account with this email address already exists. Sign in instead.',
            'password.confirmed' => 'The two passwords do not match.',
        ];
    }
}
