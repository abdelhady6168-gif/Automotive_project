<?php

namespace App\Services;

use App\Models\Vehicle;
use InvalidArgumentException;

/**
 * Prepares the eight-scene 3D studio of a vehicle page (concept:
 * src/components/three/Vehicle3DExperience.tsx and src/data/vehicle3D.ts)
 * and the Jesko's dedicated 3D experience (JeskoExperience.tsx).
 *
 * The settings come from config/vehicle_3d.php. This class is the only code
 * that reads that file, so moving the settings into the database later
 * (Admin Panel stage) only changes this class.
 */
class Vehicle3DService
{
    /** Framing values a vehicle entry may override. */
    private const FRAMING_KEYS = [
        'scale', 'position', 'rotation',
        'camera_distance', 'camera_height', 'target_height', 'field_of_view',
    ];

    /**
     * Everything the studio section needs, or null for a vehicle with a
     * dedicated experience (the Jesko), which has its own page instead.
     * A vehicle without an entry in config/vehicle_3d.php gets the default
     * entry (defaultEntry()): the studio with "3D model reserved".
     *
     * @return array{
     *     modelPath: string, modelUrl: ?string, modelAvailable: bool,
     *     framing: array{scale: float, position: float[], rotation: float[],
     *         cameraDistance: float, cameraHeight: float, targetHeight: float, fieldOfView: float},
     *     scenes: list<array{title: string, copy: string, stat: string}>
     * }|null
     */
    public function studioFor(Vehicle $vehicle): ?array
    {
        // The Jesko has its own dedicated experience instead of the shared studio.
        if ($vehicle->has_3d_experience) {
            return null;
        }

        $entry = config('vehicle_3d.vehicles')[$vehicle->slug] ?? $this->defaultEntry($vehicle);

        $preset = config('vehicle_3d.presets')[$entry['preset']]
            ?? throw new InvalidArgumentException("Unknown 3D framing preset [{$entry['preset']}] for [{$vehicle->slug}].");

        // Preset values first, then any per-vehicle overrides.
        $framing = array_merge($preset, array_intersect_key($entry, array_flip(self::FRAMING_KEYS)));
        $available = $this->modelIsAvailable($entry);

        return [
            'modelPath' => '/'.ltrim($entry['model'], '/'),   // shown in the "3D model reserved" notice
            'modelUrl' => $available ? asset($entry['model']) : null,
            'modelAvailable' => $available,
            'framing' => [
                'scale' => (float) $framing['scale'],
                'position' => array_map('floatval', $framing['position']),
                'rotation' => array_map('floatval', $framing['rotation']),   // degrees
                'cameraDistance' => (float) $framing['camera_distance'],
                'cameraHeight' => (float) $framing['camera_height'],
                'targetHeight' => (float) $framing['target_height'],
                'fieldOfView' => (float) $framing['field_of_view'],
            ],
            'scenes' => $this->scenesFor($vehicle),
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
     * eight captions from the vehicle_experiences table. Null when the
     * vehicle has no experience entry in config/vehicle_3d.php.
     *
     * @return array{modelUrl: ?string, modelAvailable: bool,
     *     scenes: list<array{title: string, copy: string, stat: string}>}|null
     */
    public function experienceFor(Vehicle $vehicle): ?array
    {
        $entry = config('vehicle_3d.experiences')[$vehicle->slug] ?? null;

        if ($entry === null || $vehicle->experience === null) {
            return null;
        }

        $available = $this->modelIsAvailable($entry);

        return [
            'modelUrl' => $available ? asset($entry['model']) : null,
            'modelAvailable' => $available,
            'scenes' => $vehicle->experience->scenes,
        ];
    }

    /**
     * A short description of a vehicle's 3D state for the Admin Panel (read
     * only; 3D management arrives in Stage 7D). Uses the same rules as the
     * public pages:
     *   'Dedicated experience'  the Jesko: its own 3D page, model available
     *   'Model available'       shared studio with an enabled, existing model
     *   'Model reserved'        shared studio, no model yet ("3D model reserved"),
     *                           including vehicles not in config/vehicle_3d.php
     *
     * @return array{label: string, available: bool}
     */
    public function statusFor(Vehicle $vehicle): array
    {
        $experience = config('vehicle_3d.experiences')[$vehicle->slug] ?? null;
        if ($vehicle->has_3d_experience && $experience !== null) {
            $available = $this->modelIsAvailable($experience);

            return ['label' => $available ? 'Dedicated experience' : 'Dedicated experience, model missing', 'available' => $available];
        }

        $entry = config('vehicle_3d.vehicles')[$vehicle->slug] ?? $this->defaultEntry($vehicle);

        return $this->modelIsAvailable($entry)
            ? ['label' => 'Model available', 'available' => true]
            : ['label' => 'Model reserved', 'available' => false];
    }

    /**
     * How many configured 3D models are actually available (switched on and
     * file present), using the same rule as the public pages, and how many
     * are configured in total. Shown on the admin dashboard.
     *
     * @return array{available: int, total: int}
     */
    public function modelCounts(): array
    {
        $entries = [...config('vehicle_3d.vehicles'), ...config('vehicle_3d.experiences')];

        return [
            'available' => count(array_filter($entries, fn (array $entry) => $this->modelIsAvailable($entry))),
            'total' => count($entries),
        ];
    }

    /**
     * The settings for a vehicle that has no entry in config/vehicle_3d.php
     * yet (e.g. one created in the Admin Panel): the standard coupe framing,
     * the path where its model would go, and loading switched OFF. Its page
     * then shows the studio with "3D model reserved", like every other
     * vehicle without a model. Stage 7D makes these settings editable.
     */
    private function defaultEntry(Vehicle $vehicle): array
    {
        return [
            'preset' => 'coupe',
            'model' => "models/vehicles/{$vehicle->slug}.glb",
            'enabled' => false,
        ];
    }

    /**
     * A model is only loaded when it is switched on AND its file exists, so a
     * missing file never causes a failed request on the page.
     */
    private function modelIsAvailable(array $entry): bool
    {
        return ($entry['enabled'] ?? false) === true
            && is_file(public_path($entry['model']));
    }
}
