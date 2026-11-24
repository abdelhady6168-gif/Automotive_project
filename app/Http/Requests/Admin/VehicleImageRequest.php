<?php

namespace App\Http\Requests\Admin;

use App\Models\VehicleImage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates a vehicle photograph (add and edit) before
 * Admin\VehicleImageController::store()/update() runs.
 *
 * The file checks look at the file's real CONTENT, not at what the browser
 * or the file name claims:
 *   mimes       Laravel guesses the type from the file's bytes (PHP fileinfo),
 *               so "notes.txt" renamed to "photo.jpg" is rejected;
 *   dimensions  reads the real width from the image header (getimagesize).
 * Nothing is resized or recompressed: the image is stored as uploaded.
 */
class VehicleImageRequest extends FormRequest
{
    /** Maximum file size in kilobytes (5 MB). */
    public const MAX_KILOBYTES = 5 * 1024;

    /** Minimum width in pixels; the public pages show photographs up to full width. */
    public const MIN_WIDTH = 1200;

    public function authorize(): bool
    {
        return true; // only administrators reach this (route middleware "admin")
    }

    /** True when adding a photograph, false when editing one. */
    private function isCreating(): bool
    {
        return $this->route('image') === null;
    }

    public function rules(): array
    {
        return [
            // Required when adding; optional when editing (a new file = replace).
            'photo' => [
                $this->isCreating() ? 'required' : 'nullable',
                'file',
                'mimes:jpg,jpeg,png,webp',
                'max:'.self::MAX_KILOBYTES,
                'dimensions:min_width='.self::MIN_WIDTH,
            ],
            // Chosen when adding; fixed afterwards (each type has its own order).
            'type' => $this->isCreating()
                ? ['required', Rule::in([VehicleImage::TYPE_EXTERIOR, VehicleImage::TYPE_INTERIOR])]
                : ['exclude'],

            // Description and credits: every photograph must keep its attribution.
            'alt' => ['required', 'string', 'max:255'],
            'creator' => ['required', 'string', 'max:255'],
            'source_name' => ['required', 'string', 'max:255'],
            'source_url' => ['required', 'url:http,https', 'max:500'],
            'license' => ['required', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'photo.required' => 'Choose a photograph to upload.',
            'photo.mimes' => 'The photograph must be a JPEG, PNG or WebP image.',
            'photo.max' => 'The photograph may not be larger than 5 MB.',
            'photo.dimensions' => 'The photograph must be at least '.self::MIN_WIDTH.' pixels wide.',
            'photo.uploaded' => 'The photograph could not be uploaded. It may be larger than the server allows.',
        ];
    }

    public function attributes(): array
    {
        return [
            'alt' => 'description',
            'source_name' => 'source',
            'source_url' => 'source address',
            'license' => 'licence',
        ];
    }
}
