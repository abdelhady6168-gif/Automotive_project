<?php

namespace App\Services\Models;

/**
 * Turns a measurement (VehicleModelAnalyzer) into framing SUGGESTIONS for the
 * Admin Panel's "Check size": scale, position Y and camera distance.
 *
 * Pure calculation: it reads no file and no database row, and saves nothing.
 * An administrator who agrees types the values into the framing form.
 *
 *   suggested scale = target length of the preset ÷ length measured in the FILE
 *
 * The saved scale is never part of that calculation. It is shown only for
 * comparison, and a suggestion always REPLACES it (framing has exactly one
 * scale: override ?? preset). Multiplying the two would apply a scale twice.
 *
 * Lengths are studio units, a visual target (config vehicle_3d.calibration),
 * not real-world measurements. Which end of a vehicle is the front is never
 * guessed. Anything uncertain is withheld and explained, never clamped.
 */
class CalibrationAdvisor
{
    /** The limits of the framing form's scale field (FramingRequest) and its decimals. */
    private const SCALE_MIN = 0.01;

    private const SCALE_MAX = 100;

    private const SCALE_DECIMALS = 3;

    /** The limit of the form's camera distance, and how finely a larger one is searched. */
    private const CAMERA_MAX = 60;

    private const CAMERA_STEP = 0.1;

    /**
     * The public studio's camera path and turning frame, as in
     * resources/js/three/vehicle-studio-scene.js (createCameraPoints: x and z
     * as fractions of the camera distance, y of the camera height) and
     * studio-room.js (FRAME_TURN, radians over the whole scroll).
     */
    private const CAMERA_POINTS = [
        [0.65, 1, 0.85], [0.28, 0.62, 0.68], [-0.34, 0.78, 0.68], [-0.82, 0.92, 0],
        [-0.48, 0.7, -0.7], [0.24, 0.55, -0.48], [0.5, 0.82, 0.12], [0.72, 1.28, 0.88],
    ];

    private const FRAME_TURN = 0.22;

    private const CAMERA_SAMPLES = 350;

    /** Notes after which the website's placement box can differ from the drawn vertices. */
    private const GROUNDING_CODES = ['skins', 'morph_targets', 'unused_vertices', 'invalid_unused_vertices', 'missing_vertices'];

    /**
     * @param  array<string, mixed>  $report  a complete report of VehicleModelAnalyzer
     * @param  string  $preset  the vehicle's framing preset
     * @param  array<string, mixed>  $framing  the framing in use (Vehicle3DService::framing())
     * @return array{target: ?float, length: ?float, rows: list<array{setting: string, current: string, suggested: ?string, why: string}>, notes: list<string>}
     */
    public function advise(array $report, string $preset, array $framing): array
    {
        $target = config("vehicle_3d.calibration.display_lengths.{$preset}");
        $target = $target === null ? null : (float) $target;
        $length = max($report['bounds']['dimensions']['x'], $report['bounds']['dimensions']['z']);

        $problem = $this->whyNoScale($report, $target, $framing);
        $exact = $problem === null ? $target / $length : null;
        $scale = $exact === null ? null : round($exact, self::SCALE_DECIMALS);
        if ($scale !== null && ($exact < self::SCALE_MIN || $exact > self::SCALE_MAX)) {
            $problem = 'The file would need a scale of '.$this->number($exact, 5).', but the form accepts only '
                .self::SCALE_MIN.' to '.self::SCALE_MAX.'. The value was not adjusted; the file itself would have to be exported at another size.';
            $scale = null;
        }

        return [
            'target' => $target,
            'length' => $length,
            'rows' => [
                $this->scaleRow($scale, $exact, $problem, $target, $length, $framing),
                $this->positionRow($scale, $report, $framing),
                $this->cameraRow($scale, $report, $preset, $framing),
            ],
            'notes' => $this->notes($report),
        ];
    }

    /** Why no scale can be suggested, or null if one can. */
    private function whyNoScale(array $report, ?float $target, array $framing): ?string
    {
        $size = $report['bounds']['dimensions'];
        $axis = $report['longestAxis']['axis'];

        if ($report['confidence'] === 'low') {
            return 'The measurement has low confidence, so it is not used. See the notes.';
        }
        if ($target === null || $target <= 0) {
            return 'This preset has no target length.';
        }
        if ($this->isTilted($framing)) {
            return 'Rotation X or Z is in use, so the measured length and height are not what the website shows.';
        }
        if ($axis === 'y') {
            return 'The model is taller than it is long. It may lie on its side or contain other parts.';
        }
        if ($report['longestAxis']['tiedWith'] !== []) {
            return 'Two sides are about equally long, so the length of the vehicle cannot be told.';
        }

        $length = $size[$axis];
        $limits = config('vehicle_3d.calibration.proportions');
        $width = $size[$axis === 'z' ? 'x' : 'z'] / $length;
        $height = $size['y'] / $length;
        foreach (['width' => $width, 'height' => $height] as $name => $ratio) {
            if ($ratio < $limits[$name][0] || $ratio > $limits[$name][1]) {
                return "The {$name} is ".$this->number($ratio, 2)." of the length; {$limits[$name][0]} to {$limits[$name][1]} is expected for a vehicle. The file may contain more than the vehicle.";
            }
        }

        return null;
    }

    private function scaleRow(?float $scale, ?float $exact, ?string $problem, ?float $target, float $length, array $framing): array
    {
        $current = $framing['scale'];
        $shown = $current * $length;
        $row = [
            'setting' => 'Scale',
            'current' => $this->number($current).' (length '.$this->number($shown, 2).' studio units)',
            'suggested' => null,
            'why' => (string) $problem,
        ];
        if ($scale === null) {
            return $row;
        }

        $why = 'Makes the length '.$this->number($target).' studio units. ';
        $tolerance = config('vehicle_3d.calibration.tolerance');
        $why .= match (true) {
            abs($current - $scale) < 10 ** -self::SCALE_DECIMALS / 2 => 'Already in use; nothing to change.',
            default => 'Replace '.$this->number($current).' with '.$this->number($scale).'; do not multiply them.',
        };
        if (abs($shown / $target - 1) <= $tolerance && abs($current - $scale) >= 10 ** -self::SCALE_DECIMALS / 2) {
            $why .= ' Optional: the current length is already within '.$this->number($tolerance * 100).' % of the target.';
        }
        $error = abs($scale / $exact - 1);
        if ($error >= 0.001) {
            $why .= ' Rounded to three decimals, which changes the size by '.$this->number($error * 100, 1).' %.';
        }

        return [...$row, 'suggested' => $this->number($scale), 'why' => $why];
    }

    private function positionRow(?float $scale, array $report, array $framing): array
    {
        $plinth = (float) config('vehicle_3d.calibration.plinth_top');
        $row = ['setting' => 'Position Y', 'current' => $this->number($framing['position'][1]), 'suggested' => null];

        if ($scale === null) {
            return [...$row, 'why' => 'Only suggested together with a scale.'];
        }
        if (array_intersect(array_column($report['warnings'], 'code'), self::GROUNDING_CODES) !== []) {
            return [...$row, 'why' => 'The website may place this model by a larger box than its visible parts (see the notes), so the height has to be judged by eye.'];
        }

        return [
            ...$row,
            'suggested' => $this->number($plinth),
            'why' => 'Approximately the top of the plinth. '.(abs($framing['position'][1] - $plinth) < 0.0005
                ? 'Already in use; nothing to change.'
                : 'Check it by eye: the lowest part of a model is not always a tyre.'),
        ];
    }

    private function cameraRow(?float $scale, array $report, string $preset, array $framing): array
    {
        $usual = (float) config("vehicle_3d.presets.{$preset}.camera_distance");
        $current = $framing['cameraDistance'];
        $row = ['setting' => 'Camera distance', 'current' => $this->number($current), 'suggested' => null];
        $now = null;
        if (! $this->isTilted($framing) && $report['confidence'] !== 'low') {
            $now = $this->clearance($report, $framing['scale'], $framing['position'][1], $current, $framing);
            $row['current'] .= $now <= 0 ? ' (the camera enters the model)' : ' (nearest '.$this->number($now, 1).')';
        }
        if ($scale === null) {
            return [...$row, 'why' => 'Only suggested together with a scale.'];
        }

        $minimum = (float) config('vehicle_3d.calibration.camera_clearance');
        $plinth = (float) config('vehicle_3d.calibration.plinth_top');
        $distance = null;
        $steps = (int) floor((self::CAMERA_MAX - $usual) / self::CAMERA_STEP + 1e-9);
        for ($i = 0; $i <= $steps; $i++) {
            $candidate = round($usual + $i * self::CAMERA_STEP, 2);
            if ($this->clearance($report, $scale, $plinth, $candidate, $framing) >= $minimum) {
                $distance = $candidate;
                break;
            }
        }

        return match (true) {
            $distance === null => [...$row, 'why' => 'No distance up to '.self::CAMERA_MAX.' keeps the camera clear of the model.'],
            $distance > $usual => [...$row, 'suggested' => $this->number($distance),
                'why' => "With the suggested scale, the preset's ".$this->number($usual).' would bring the camera too close to the model.'],
            default => [...$row, 'suggested' => 'Leave empty ('.$this->number($usual).')',
                'why' => "With the suggested scale, the preset's distance keeps the camera about ".$this->number($this->clearance($report, $scale, $plinth, $usual, $framing), 1)
                    .' studio units or more from the model.'.(abs($current - $usual) < 0.005 ? ' Already in use; nothing to change.' : '')],
        };
    }

    /** @return list<string> */
    private function notes(array $report): array
    {
        $notes = array_column($report['warnings'], 'message');
        if ($report['longestAxis']['axis'] === 'x') {
            $notes[] = 'The model is longest along X. The studio shows vehicles lengthways along Z, so it may need a quarter turn. Which end is the front cannot be told from the file.';
        }

        return $notes;
    }

    /** Rotation X or Z other than full turns: the file's height is then not the height shown. */
    private function isTilted(array $framing): bool
    {
        return fmod($framing['rotation'][0], 360) != 0 || fmod($framing['rotation'][2], 360) != 0;
    }

    /**
     * The smallest distance between the camera path and the model's box on the
     * plinth, over the whole scroll (0 = the path passes through the box).
     * The box is larger than the car at its corners, so this errs on the safe side.
     */
    private function clearance(array $report, float $scale, float $bottom, float $distance, array $framing): float
    {
        $half = array_map(fn ($length) => $length * $scale / 2, $report['bounds']['dimensions']);
        $top = $bottom + 2 * $half['y'];
        $last = count(self::CAMERA_POINTS) - 1;
        $smallest = INF;

        for ($i = 0; $i <= self::CAMERA_SAMPLES; $i++) {
            $progress = $i / self::CAMERA_SAMPLES;
            $index = min($last - 1, (int) floor($progress * $last));
            $t = $progress * $last - $index;
            $t = $t * $t * (3 - 2 * $t); // smoothstep, as in the scene
            [$x, $y, $z] = array_map(fn ($a, $b) => $a + ($b - $a) * $t, self::CAMERA_POINTS[$index], self::CAMERA_POINTS[$index + 1]);

            // Into the turning frame, then into the vehicle's own axes.
            [$x, $z] = $this->turn($x * $distance, $z * $distance, $progress * self::FRAME_TURN);
            [$x, $z] = $this->turn($x - $framing['position'][0], $z - $framing['position'][2], deg2rad($framing['rotation'][1]));
            $y *= $framing['cameraHeight'];

            $smallest = min($smallest, sqrt(
                max(0, abs($x) - $half['x']) ** 2 + max(0, $bottom - $y, $y - $top) ** 2 + max(0, abs($z) - $half['z']) ** 2
            ));
        }

        return $smallest;
    }

    /** World x/z seen from something turned by $angle about Y (Three.js' direction). */
    private function turn(float $x, float $z, float $angle): array
    {
        return [$x * cos($angle) - $z * sin($angle), $x * sin($angle) + $z * cos($angle)];
    }

    /** "0.267", "4.7", "100": no trailing zeros. */
    private function number(float $value, int $decimals = self::SCALE_DECIMALS): string
    {
        $text = number_format($value, $decimals, '.', '');

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }
}
