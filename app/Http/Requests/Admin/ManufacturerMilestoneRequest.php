<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a manufacturer milestone (create and edit). The display order is
 * not part of the form: the controller keeps milestones in year order.
 */
class ManufacturerMilestoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // only administrators reach this (route middleware "admin")
    }

    public function rules(): array
    {
        return [
            'year' => ['required', 'integer', 'min:1800', 'max:'.(now()->year + 1)],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:2000'],
        ];
    }
}
