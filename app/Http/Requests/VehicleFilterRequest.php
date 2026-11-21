<?php

namespace App\Http\Requests;

use App\DTOs\VehicleFilters;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the filter bar's query string: ?q=...&maker=...&sort=...
 * Used by the category pages and the vehicle directory (which also has
 * ?category=...). Category pages ignore ?category: CategoryController locks
 * the filters to the page's own category with forCategory().
 *
 * Laravel runs rules() automatically before the controller method starts.
 * If a rule fails, the controller never runs: a normal page visit is
 * redirected back, and a JavaScript request (asking for JSON) gets a 422.
 *
 * Invalid values are handled as in the concept:
 *  - search text longer than 100 characters is rejected (rule below);
 *  - an unknown sort is not rejected; VehicleFilters falls back to "Curated";
 *  - an unknown manufacturer or category is not rejected; it simply matches
 *    no vehicles, so the page shows "No machines found."
 */
class VehicleFilterRequest extends FormRequest
{
    /** The pages are public; anyone may filter them. */
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'maker' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** The validated choices as the object VehicleService understands. */
    public function filters(): VehicleFilters
    {
        return VehicleFilters::fromArray($this->validated());
    }
}
