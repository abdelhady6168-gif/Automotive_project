<?php

namespace App\Services\Models;

use App\Models\Vehicle;
use App\Models\VehicleModel;
use App\Services\Vehicle3DService;

/**
 * The Admin Panel's "Check size": measures ONE model file now and returns
 * framing suggestions for its vehicle (CalibrationAdvisor). Nothing is saved:
 * no row, no file, no session entry; the result exists only in the response.
 *
 * A result always belongs to exactly the file that was validated: its SHA-256
 * must match the vehicle_models row before, during and after the measurement.
 */
class ModelSizeCheck
{
    public function __construct(
        private VehicleModelAnalyzer $analyzer,
        private CalibrationAdvisor $advisor,
        private ModelFiles $files,
        private Vehicle3DService $vehicle3D,
    ) {}

    /**
     * @return array{model: VehicleModel, preset: string, problem: ?string, report: ?array<string, mixed>, advice: ?array<string, mixed>}
     */
    public function check(Vehicle $vehicle, VehicleModel $model): array
    {
        // Read only: a vehicle without a settings row keeps having none.
        $settings = $vehicle->threeDSettings;
        $result = [
            'model' => $model,
            'preset' => $settings?->preset ?? config('vehicle_3d.default_preset'),
            'problem' => null, 'report' => null, 'advice' => null,
        ];
        $changed = 'The model file is missing or has changed since it was validated, so it was not measured.';

        $path = $this->files->absolutePath($model->path);
        if (! $this->isUnchanged($path, $model)) {
            return [...$result, 'problem' => $changed];
        }

        $analysis = $this->analyzer->analyze($path, (int) config('vehicle_3d.calibration.timeout'));

        if (! $this->isUnchanged($path, $model)) {
            return [...$result, 'problem' => $changed];
        }
        if (! $analysis['ok']) {
            return [...$result, 'problem' => $analysis['error']];
        }
        if (! hash_equals((string) $model->sha256, $analysis['report']['file']['sha256'])) {
            return [...$result, 'problem' => $changed];
        }

        return [
            ...$result,
            'report' => $analysis['report'],
            'advice' => $this->advisor->advise($analysis['report'], $result['preset'], $this->vehicle3D->framing($settings)),
        ];
    }

    private function isUnchanged(string $path, VehicleModel $model): bool
    {
        clearstatcache(true, $path);

        return is_file($path) && hash_equals((string) $model->sha256, (string) hash_file('sha256', $path));
    }
}
