<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The optimisation form: a profile (Performance / Balanced / High Quality)
 * whose values the advanced controls start from and may change.
 */
class OptimizeModelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // only administrators reach this (route middleware "admin")
    }

    public function rules(): array
    {
        return [
            'profile' => ['required', Rule::in([...array_keys(config('vehicle_3d.profiles')), 'custom'])],
            'texture' => ['required', 'integer', Rule::in([1024, 2048, 4096])],
            'geometry' => ['required', 'integer', 'min:10', 'max:100'],
            'compression' => ['required', Rule::in(['none', 'meshopt', 'draco'])],
        ];
    }

    public function attributes(): array
    {
        return ['texture' => 'texture resolution', 'geometry' => 'geometry retention'];
    }

    /**
     * The settings to use. If the advanced values differ from the chosen
     * profile's, the run is recorded as "custom", so the history is honest.
     *
     * @return array{profile: string, texture: int, geometry: int, compression: string}
     */
    public function settings(): array
    {
        $values = [
            'texture' => (int) $this->validated('texture'),
            'geometry' => (int) $this->validated('geometry'),
            'compression' => $this->validated('compression'),
        ];
        $profile = config('vehicle_3d.profiles.'.$this->validated('profile'));
        $matches = $profile && array_intersect_key($profile, $values) == $values;

        return ['profile' => $matches ? $this->validated('profile') : 'custom', ...$values];
    }
}
