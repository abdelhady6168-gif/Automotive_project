<?php

namespace App\Http\Requests\Admin;

use App\Services\Models\ModelInspector;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * Validates an uploaded .glb before anything is stored. The CONTENT decides:
 * ModelInspector::quickCheck() reads the GLB header (signature "glTF",
 * version 2, declared length, JSON chunk, no external files). The full
 * validation then runs in ModelLibrary after the file is stored.
 */
class UploadModelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // only administrators reach this (route middleware "admin")
    }

    public function rules(): array
    {
        return [
            'model_file' => [
                'required',
                'file',
                'max:'.self::maxKilobytes(),
                function (string $attribute, mixed $file, Closure $fail) {
                    if (! $file instanceof UploadedFile) {
                        return;
                    }
                    if (strtolower($file->getClientOriginalExtension()) !== 'glb') {
                        $fail('Only .glb files (binary glTF) can be uploaded.');

                        return;
                    }
                    if ($problem = app(ModelInspector::class)->quickCheck($file->getRealPath())) {
                        $fail($problem);
                    }
                },
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'model_file.required' => 'Choose a .glb file to upload.',
            'model_file.max' => 'The file is larger than the upload limit of '.self::maxMegabytes().' MB. Copy it into public/models and use "Register existing model" instead.',
            'model_file.uploaded' => 'The file could not be uploaded; it may be larger than the server allows ('.self::maxMegabytes().' MB).',
        ];
    }

    /**
     * The effective limit: the smaller of the configured limit and PHP's
     * own limits (upload_max_filesize and post_max_size in php.ini).
     */
    public static function maxKilobytes(): int
    {
        $limits = [
            (int) config('vehicle_3d.models.upload_max_mb') * 1024 * 1024,
            self::iniBytes(ini_get('upload_max_filesize')),
            self::iniBytes(ini_get('post_max_size')),
        ];

        return intdiv(min(array_filter($limits, fn (int $bytes) => $bytes > 0)), 1024);
    }

    public static function maxMegabytes(): int
    {
        return intdiv(self::maxKilobytes(), 1024);
    }

    /** "40M" -> 41943040 (php.ini shorthand). */
    private static function iniBytes(string|false $value): int
    {
        $value = trim((string) $value);
        $number = (int) $value;

        return match (strtoupper(substr($value, -1))) {
            'G' => $number * 1024 ** 3,
            'M' => $number * 1024 ** 2,
            'K' => $number * 1024,
            default => $number,
        };
    }
}
