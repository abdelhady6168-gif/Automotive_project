<?php

namespace App\Http\Requests\Admin;

use App\Models\Manufacturer;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Validates the manufacturer form (create and edit) before
 * Admin\ManufacturerController::store()/update() runs.
 */
class ManufacturerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // only administrators reach this (route middleware "admin")
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'slug' => Str::slug((string) ($this->input('slug') ?: $this->input('name'))),
            // An unticked checkbox sends nothing; treat that as "no page".
            'has_page' => $this->boolean('has_page'),
        ]);
    }

    public function rules(): array
    {
        /** @var Manufacturer|null $manufacturer the one being edited (null when creating) */
        $manufacturer = $this->route('manufacturer');

        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('manufacturers', 'name')->ignore($manufacturer)],
            'slug' => [
                'required', 'string', 'max:255',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('manufacturers', 'slug')->ignore($manufacturer),
            ],
            'sort_order' => ['required', 'integer', 'min:1', 'max:999'],

            // The public homepage links every manufacturer whose has_page is
            // on. Without page content that link would lead to a 404, so the
            // page can only be switched on once its content exists (Stage 7E
            // adds the page editor; today only Porsche has content).
            'has_page' => ['boolean', function (string $attribute, mixed $value, Closure $fail) use ($manufacturer) {
                if ($value && ! $manufacturer?->page()->exists()) {
                    $fail('A manufacturer page can only be published once its page content exists.');
                }
            }],

            // Shown in the hero of the manufacturer page, so required when it has one.
            'founded_year' => ['nullable', 'required_if:has_page,true', 'integer', 'min:1800', 'max:'.now()->year],
            'founder' => ['nullable', 'required_if:has_page,true', 'string', 'max:255'],
            'home_city' => ['nullable', 'required_if:has_page,true', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'slug.regex' => 'The slug may only contain lowercase letters, numbers and single hyphens.',
            'required_if' => 'The :attribute is shown on the manufacturer page, so it is required while the page is published.',
        ];
    }

    /** Readable field names in the messages. */
    public function attributes(): array
    {
        return [
            'sort_order' => 'order',
            'has_page' => 'manufacturer page',
            'founded_year' => 'founding year',
            'home_city' => 'home city',
        ];
    }

    public static function nextSortOrder(): int
    {
        return (int) Manufacturer::max('sort_order') + 1;
    }
}
