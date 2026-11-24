<?php

namespace App\Http\Requests\Admin;

use App\Enums\VehicleTone;
use App\Models\Manufacturer;
use App\Models\Vehicle;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Validates the vehicle form (create and edit) before
 * Admin\VehicleController::store()/update() runs.
 *
 * Which fields are required: every vehicle column is NOT NULL in the
 * database, and the public vehicle page shows all of them in fixed places
 * (hero, specification table, design and interior sections), so they are
 * all required. Where a figure is genuinely unknown (acceleration, torque),
 * the placeholder "—" is accepted, as the Jesko already uses for 0–60.
 *
 * The slug is only part of the form when creating: after that it is locked,
 * because the 3D settings (config/vehicle_3d.php), the Jesko's related
 * vehicles and some fixed links refer to vehicles by slug.
 */
class VehicleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // only administrators reach this (route middleware "admin")
    }

    /** True for the create form (POST), false for the edit form (PUT/PATCH). */
    private function isCreating(): bool
    {
        return $this->route('vehicle') === null;
    }

    /**
     * Before the rules: a new vehicle without a slug gets one from its
     * manufacturer and model, like the existing ones ("bmw" + "M4 CSL" ->
     * "bmw-m4-csl").
     */
    protected function prepareForValidation(): void
    {
        if (! $this->isCreating()) {
            return;
        }

        $slug = $this->input('slug');
        if (blank($slug)) {
            $manufacturerSlug = Manufacturer::find($this->input('manufacturer_id'))?->slug;
            $slug = trim($manufacturerSlug.' '.$this->input('model'));
        }

        $this->merge(['slug' => Str::slug((string) $slug)]);
    }

    public function rules(): array
    {
        $rules = [
            // Relationships: must be existing rows.
            'manufacturer_id' => ['required', 'integer', Rule::exists('manufacturers', 'id')],
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')],

            // Identity
            'model' => ['required', 'string', 'max:100'],
            'generation' => ['required', 'string', 'max:100'],
            'tone' => ['required', Rule::enum(VehicleTone::class)],
            'sort_order' => ['required', 'integer', 'min:1', 'max:999'],

            // Headline figures
            'power_hp' => ['required', 'integer', 'min:1', 'max:5000'],
            'power' => ['required', 'string', 'max:50', $this->powerMatchesNumber(...)],
            'acceleration' => ['required', 'string', 'max:50'],
            'top_speed' => ['required', 'string', 'max:50'],

            // Technical specifications
            'powertrain' => ['required', 'string', 'max:255'],
            'torque' => ['required', 'string', 'max:50'],
            'transmission' => ['required', 'string', 'max:255'],
            'drivetrain' => ['required', 'string', 'max:255'],

            // Editorial texts
            'descriptor' => ['required', 'string', 'max:255'],
            'headline' => ['required', 'string', 'max:255'],
            'design_text' => ['required', 'string', 'max:1000'],
            'engineering_text' => ['required', 'string', 'max:1000'],
            'interior_title' => ['required', 'string', 'max:255'],
            'interior_text' => ['required', 'string', 'max:1000'],
        ];

        if ($this->isCreating()) {
            $rules['slug'] = [
                'required', 'string', 'max:255',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('vehicles', 'slug'),
            ];
        }
        // When editing there is no 'slug' rule, so a submitted slug is simply
        // not part of validated() and can never change the saved one.

        return $rules;
    }

    /**
     * "671 HP" must go with power_hp 671: the text is shown on the website,
     * the number is used for sorting by power. Both must say the same thing.
     */
    private function powerMatchesNumber(string $attribute, mixed $value, Closure $fail): void
    {
        $digits = preg_replace('/\D/', '', (string) $value);
        if (is_numeric($this->input('power_hp')) && (int) $digits !== (int) $this->input('power_hp')) {
            $fail('The power text and the horsepower number must match, e.g. “671 HP” and 671.');
        }
    }

    public function messages(): array
    {
        return [
            'slug.unique' => 'A vehicle with this slug already exists. Change the model name or enter a different slug.',
            'slug.regex' => 'The slug may only contain lowercase letters, numbers and single hyphens.',
            'tone' => 'Choose one of the listed tones.',
        ];
    }

    public function attributes(): array
    {
        return [
            'manufacturer_id' => 'manufacturer',
            'category_id' => 'category',
            'sort_order' => 'order',
            'power_hp' => 'horsepower number',
            'power' => 'power text',
            'acceleration' => '0–60 MPH',
            'top_speed' => 'top speed',
            'design_text' => 'exterior design text',
            'engineering_text' => 'engineering text',
            'interior_title' => 'interior title',
            'interior_text' => 'interior text',
        ];
    }

    public static function nextSortOrder(): int
    {
        return (int) Vehicle::max('sort_order') + 1;
    }
}
