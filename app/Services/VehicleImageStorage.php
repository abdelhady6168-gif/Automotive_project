<?php

namespace App\Services;

use App\Models\Vehicle;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Saves and deletes vehicle photograph FILES uploaded in the Admin Panel.
 * (The database rows are handled by Admin\VehicleImageController.)
 *
 * Two kinds of photograph exist side by side:
 *   images/vehicles/…   committed with the project (the original 139).
 *                       NEVER deleted or changed by this class.
 *   uploads/vehicles/…  uploaded in the Admin Panel, stored on the
 *                       "uploads" disk (public/uploads, excluded from Git).
 *
 * Both are stored in vehicle_images.path the same way, relative to /public,
 * so the public pages show them with asset($path) without any change.
 */
class VehicleImageStorage
{
    /** The beginning of every path this class may write or delete. */
    private const PREFIX = 'uploads/';

    private const DISK = 'uploads';

    /**
     * Saves an uploaded photograph and returns its path relative to /public,
     * e.g. "uploads/vehicles/bmw-m5/Xk3…9a.jpg".
     *
     * The file name is random (hashName()), with the extension taken from the
     * file's real content, so a visitor's file name is never used. The image
     * is stored exactly as uploaded: no resizing or recompression.
     */
    public function store(UploadedFile $file, Vehicle $vehicle): string
    {
        $folder = 'vehicles/'.$vehicle->slug;
        $name = $file->hashName();

        Storage::disk(self::DISK)->putFileAs($folder, $file, $name);

        // Verify before anyone relies on it (e.g. before an old file is deleted).
        $stored = "{$folder}/{$name}";
        if (! Storage::disk(self::DISK)->exists($stored) || Storage::disk(self::DISK)->size($stored) === 0) {
            throw new RuntimeException('The uploaded photograph could not be saved.');
        }

        return self::PREFIX.$stored;
    }

    /** Was this photograph uploaded in the Admin Panel (and not committed with the project)? */
    public function isUploaded(?string $path): bool
    {
        return $path !== null
            && str_starts_with($path, self::PREFIX)
            && ! str_contains($path, '..'); // never step outside public/uploads
    }

    /**
     * Deletes an uploaded photograph's file. Any other path (a committed
     * image in public/images, or anything suspicious) is left untouched.
     */
    public function delete(?string $path): void
    {
        if ($this->isUploaded($path)) {
            Storage::disk(self::DISK)->delete(Str::after($path, self::PREFIX));
        }
    }
}
