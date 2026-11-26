<?php

namespace App\Http\Requests\Admin;

use App\Models\Vehicle3DSetting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The shared studio's framing for one vehicle: a preset plus optional
 * overrides. An empty override field means "use the preset's value".
 */
class FramingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // only administrators reach this (route middleware "admin")
    }

    public function rules(): array
    {
        return [
            'preset' => ['required', Rule::in(array_keys(config('vehicle_3d.presets')))],
            'scale' => ['nullable', 'numeric', 'min:0.01', 'max:100'],
            'position_x' => ['nullable', 'numeric', 'min:-50', 'max:50'],
            'position_y' => ['nullable', 'numeric', 'min:-50', 'max:50'],
            'position_z' => ['nullable', 'numeric', 'min:-50', 'max:50'],
            'rotation_x' => ['nullable', 'numeric', 'min:-360', 'max:360'],
            'rotation_y' => ['nullable', 'numeric', 'min:-360', 'max:360'],
            'rotation_z' => ['nullable', 'numeric', 'min:-360', 'max:360'],
            'camera_distance' => ['nullable', 'numeric', 'min:1', 'max:60'],
            'camera_height' => ['nullable', 'numeric', 'min:-10', 'max:30'],
            'target_height' => ['nullable', 'numeric', 'min:-10', 'max:30'],
            'field_of_view' => ['nullable', 'numeric', 'min:10', 'max:120'],
        ];
    }

    /** Empty fields become null ("use the preset"). */
    public function framing(): array
    {
        $data = $this->validated();
        foreach (Vehicle3DSetting::FRAMING_FIELDS as $field) {
            $data[$field] = ($data[$field] ?? null) === null || $data[$field] === '' ? null : (float) $data[$field];
        }

        return $data;
    }
}
