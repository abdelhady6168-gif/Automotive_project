<?php

namespace App\Services\Models;

use App\Models\Vehicle;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Where 3D model FILES live, and which ones the application may delete.
 *
 *   registered files  public/models/…   used in place; NEVER copied, moved,
 *                                       changed or deleted (e.g. the Jesko)
 *   uploaded files    public/uploads/models/{slug}/originals/…   (Git-ignored)
 *   optimised files   public/uploads/models/{slug}/optimized/…   (Git-ignored)
 *
 * Every path is stored relative to /public, so asset($path) is its URL.
 */
class ModelFiles
{
    private const DISK = 'uploads';

    /** The only folder whose files may ever be deleted: our own uploads/optimisations. */
    private const MANAGED_PREFIX = 'uploads/models/';

    /** The folder "Register existing model" lists. */
    public function registeredRoot(): string
    {
        return rtrim(str_replace('\\', '/', config('vehicle_3d.models.registered_root')), '/');
    }

    /**
     * Every .glb file in the registered root (and its subfolders), as paths
     * relative to /public, e.g. "models/jesko/koenigsegg-jesko-attack.glb".
     * Registration only accepts a path from THIS list, which rules out
     * "../" tricks and files outside the folder completely.
     *
     * @return list<string>
     */
    public function registrableFiles(): array
    {
        $root = $this->registeredRoot();
        $public = rtrim(str_replace('\\', '/', public_path()), '/');
        if (! is_dir($root) || ! str_starts_with($root.'/', $public.'/')) {
            return [];
        }

        return collect(File::allFiles($root))
            ->filter(fn ($file) => strtolower($file->getExtension()) === 'glb' && $file->isReadable())
            ->map(fn ($file) => Str::after(str_replace('\\', '/', $file->getPathname()), $public.'/'))
            ->sort()
            ->values()
            ->all();
    }

    /** Saves an uploaded original under a random name and returns its path. */
    public function storeUpload(UploadedFile $file, Vehicle $vehicle): string
    {
        $folder = $this->folder($vehicle, 'originals');
        $name = Str::random(40).'.glb';
        Storage::disk(self::DISK)->putFileAs($folder, $file, $name);

        $path = 'uploads/'.$folder.'/'.$name;
        if (! is_file($this->absolutePath($path)) || filesize($this->absolutePath($path)) === 0) {
            throw new RuntimeException('The uploaded model could not be saved.');
        }

        return $path;
    }

    /** A new, unused path for an optimised copy (the folder is created). */
    public function newOptimizedPath(Vehicle $vehicle): string
    {
        $folder = $this->folder($vehicle, 'optimized');
        Storage::disk(self::DISK)->makeDirectory($folder);

        return 'uploads/'.$folder.'/'.Str::random(40).'.glb';
    }

    /** The file's location on disk. */
    public function absolutePath(string $path): string
    {
        return str_starts_with($path, 'uploads/')
            ? Storage::disk(self::DISK)->path(Str::after($path, 'uploads/'))
            : public_path($path);
    }

    public function exists(string $path): bool
    {
        return is_file($this->absolutePath($path));
    }

    /** True for files this application created (and may therefore delete). */
    public function isManaged(string $path): bool
    {
        return str_starts_with($path, self::MANAGED_PREFIX) && ! str_contains($path, '..');
    }

    /** Deletes a file we created; registered files (public/models) are never touched. */
    public function delete(?string $path): void
    {
        if ($path !== null && $this->isManaged($path)) {
            Storage::disk(self::DISK)->delete(Str::after($path, 'uploads/'));
            Storage::disk(self::DISK)->delete(Str::after($path, 'uploads/').'.partial');
        }
    }

    private function folder(Vehicle $vehicle, string $kind): string
    {
        return trim(config('vehicle_3d.models.upload_folder'), '/').'/'.$vehicle->slug.'/'.$kind;
    }
}
