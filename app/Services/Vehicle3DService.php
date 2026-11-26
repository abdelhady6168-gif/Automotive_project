<?php

namespace App\Services;

use App\Models\Vehicle;
use App\Models\Vehicle3DSetting;
use App\Models\VehicleModel;
use App\Services\Models\ModelFiles;
use InvalidArgumentException;

/**
 * Prepares the eight-scene 3D studio of a vehicle page (concept:
 * src/components/three/Vehicle3DExperience.tsx and src/data/vehicle3D.ts)
 * and the Jesko's dedicated 3D experience (JeskoExperience.tsx).
 *
 * This is the ONLY class the public pages use for 3D settings. Since
 * Stage 7D it reads them from the database (Admin Panel, 3D models):
 *   vehicle_3d_settings  framing preset + overrides, published model
 *   vehicle_models       the published model's file
 * plus config/vehicle_3d.php for the presets and the Jesko fallback file.
 */
class Vehicle3DService
{
    public function __construct(private ModelFiles $files) {}

    /**
     * Everything the studio section needs, or null for a vehicle with a
     * dedicated experience (the Jesko), which has its own page instead.
     * A vehicle without a settings row uses the default preset; without a
     * published model the studio shows "3D model reserved".
     *
     * @return array{
     *     modelPath: string, modelUrl: ?string, modelAvailable: bool,
     *     framing: array{scale: float, position: float[], rotation: float[],
     *         cameraDistance: float, cameraHeight: float, targetHeight: float, fieldOfView: float},
     *     reflectionBrightness: float,
     *     scenes: list<array{title: string, copy: string, stat: string}>
     * }|null
     */
    public function studioFor(Vehicle $vehicle): ?array
    {
        if ($vehicle->has_3d_experience) {
            return null;
        }

        $settings = $vehicle->threeDSettings;
        $model = $this->publishedModel($settings);

        return [
            // Shown in the "3D model reserved" notice: where the model belongs.
            'modelPath' => $model ? '/'.$model->path : "/models/vehicles/{$vehicle->slug}.glb",
            'modelUrl' => $model?->url(),
            'modelAvailable' => $model !== null,
            'framing' => $this->framing($settings),
            // Multiplies the vehicle's reflection strength (Admin Panel: Public
            // studio lighting). Not set = 1.0, the default lighting.
            'reflectionBrightness' => $settings?->reflection_brightness ?? Vehicle3DSetting::REFLECTION_BRIGHTNESS_DEFAULT,
            'scenes' => $this->scenesFor($vehicle),
        ];
    }

    /**
     * The studio framing: the preset's values, then every override that is
     * set (an empty override means "use the preset").
     */
    public function framing(?Vehicle3DSetting $settings): array
    {
        $presetName = $settings?->preset ?? config('vehicle_3d.default_preset');
        $preset = config('vehicle_3d.presets')[$presetName]
            ?? throw new InvalidArgumentException("Unknown 3D framing preset [{$presetName}].");
        $pick = fn (string $field, float $default) => (float) ($settings?->{$field} ?? $default);

        return [
            'scale' => $pick('scale', $preset['scale']),
            'position' => [$pick('position_x', $preset['position'][0]), $pick('position_y', $preset['position'][1]), $pick('position_z', $preset['position'][2])],
            'rotation' => [$pick('rotation_x', $preset['rotation'][0]), $pick('rotation_y', $preset['rotation'][1]), $pick('rotation_z', $preset['rotation'][2])], // degrees
            'cameraDistance' => $pick('camera_distance', $preset['camera_distance']),
            'cameraHeight' => $pick('camera_height', $preset['camera_height']),
            'targetHeight' => $pick('target_height', $preset['target_height']),
            'fieldOfView' => $pick('field_of_view', $preset['field_of_view']),
        ];
    }

    /**
     * The eight captions shown while scrolling through the studio
     * (concept: createScenes() in Vehicle3DExperience.tsx).
     *
     * @return list<array{title: string, copy: string, stat: string}>
     */
    public function scenesFor(Vehicle $vehicle): array
    {
        return [
            ['title' => 'The Reveal', 'copy' => $vehicle->descriptor, 'stat' => $vehicle->model],
            ['title' => 'Front Design', 'copy' => 'A frontal study shaped by identity, cooling and proportion.', 'stat' => $vehicle->power],
            ['title' => 'Three-Quarter', 'copy' => $vehicle->design_text, 'stat' => $vehicle->generation],
            ['title' => 'Side Profile', 'copy' => 'Architecture, wheelbase and stance read in one continuous line.', 'stat' => $vehicle->drivetrain],
            ['title' => 'Rear Reveal', 'copy' => 'The final surfaces resolve stability, presence and visual width.', 'stat' => $vehicle->top_speed],
            ['title' => 'Engineering', 'copy' => $vehicle->engineering_text, 'stat' => $vehicle->powertrain],
            ['title' => 'Interior Study', 'copy' => $vehicle->interior_text, 'stat' => $vehicle->transmission],
            ['title' => 'Final Form', 'copy' => $vehicle->headline, 'stat' => $vehicle->manufacturer->name.' '.$vehicle->model],
        ];
    }

    /**
     * What the dedicated 3D experience (the Jesko) needs: its model and the
     * eight captions from the vehicle_experiences table. The model is the one
     * published in the Admin Panel or, until then, the configured fallback
     * file. Null when the vehicle has no experience entry in the config.
     *
     * @return array{modelUrl: ?string, modelAvailable: bool,
     *     scenes: list<array{title: string, copy: string, stat: string}>}|null
     */
    public function experienceFor(Vehicle $vehicle): ?array
    {
        $fallback = config('vehicle_3d.experiences')[$vehicle->slug] ?? null;

        if ($fallback === null || $vehicle->experience === null) {
            return null;
        }

        $url = $this->publishedModel($vehicle->threeDSettings)?->url() ?? $this->fallbackUrl($fallback);

        return [
            'modelUrl' => $url,
            'modelAvailable' => $url !== null,
            'scenes' => $vehicle->experience->scenes,
        ];
    }

    /**
     * A short description of a vehicle's 3D state for the Admin Panel, using
     * the same rules as the public pages.
     *
     * @return array{label: string, available: bool}
     */
    public function statusFor(Vehicle $vehicle): array
    {
        $published = $this->publishedModel($vehicle->threeDSettings);

        if ($vehicle->has_3d_experience) {
            if ($published) {
                return ['label' => 'Dedicated experience', 'available' => true];
            }
            $fallback = config('vehicle_3d.experiences')[$vehicle->slug] ?? null;

            return $fallback && $this->fallbackUrl($fallback)
                ? ['label' => 'Dedicated experience (fallback file)', 'available' => true]
                : ['label' => 'Dedicated experience, model missing', 'available' => false];
        }

        return $published
            ? ['label' => 'Model published', 'available' => true]
            : ['label' => 'Model reserved', 'available' => false];
    }

    /**
     * How many vehicles show a real 3D model on the website right now (a
     * published model whose file exists, or the Jesko's fallback file), out
     * of all vehicles. Shown on the admin dashboard.
     *
     * @return array{available: int, total: int}
     */
    public function modelCounts(): array
    {
        $vehicles = Vehicle::with(['threeDSettings.publishedModel', 'experience'])->get();

        return [
            'available' => $vehicles->filter(fn (Vehicle $vehicle) => $this->statusFor($vehicle)['available'])->count(),
            'total' => $vehicles->count(),
        ];
    }

    /** The published model, if its file really exists (otherwise none). */
    private function publishedModel(?Vehicle3DSetting $settings): ?VehicleModel
    {
        $model = $settings?->publishedModel;

        return $model !== null && $this->files->exists($model->path) ? $model : null;
    }

    /** The configured fallback file's URL, only if it is switched on and exists. */
    private function fallbackUrl(array $entry): ?string
    {
        return ($entry['enabled'] ?? false) === true && is_file(public_path($entry['model']))
            ? asset($entry['model'])
            : null;
    }
}
