<?php

namespace Tests\Feature;

use App\Http\Requests\Admin\FramingRequest;
use App\Models\Vehicle3DSetting;
use App\Services\Models\CalibrationAdvisor;
use App\Services\Vehicle3DService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Tests\Support\AnalyzerReports;
use Tests\TestCase;

/**
 * The calculation behind "Check size" (App\Services\Models\CalibrationAdvisor).
 * The model sizes are those the analyzer measured in the real files.
 */
class CalibrationAdvisorTest extends TestCase
{
    use AnalyzerReports;

    private const DBS = [8.00844002, 4.74329996, 17.5868607];
    private const CONTINENTAL = [0.0559815966, 0.0356769812, 0.122173869];
    private const BMW = [32.0161654, 22.7675536, 74.986157];
    private const VIPER = [0.0196675937, 0.0127934525, 0.0454230355];
    private const DB12 = [0.0213347788, 0.0132225105, 0.0472597398];

    /** The framing the website would use: the preset plus these overrides. */
    private function framing(string $preset, array $overrides = []): array
    {
        return app(Vehicle3DService::class)->framing(new Vehicle3DSetting(['preset' => $preset, ...$overrides]));
    }

    /** @return array{scale: array, position: array, camera: array, notes: array, target: ?float, length: float} */
    private function advise(array $size, string $preset = 'coupe', array $overrides = [], array $warnings = []): array
    {
        $advice = app(CalibrationAdvisor::class)->advise($this->analyzerReport($size, $warnings), $preset, $this->framing($preset, $overrides));
        $this->assertSame(['Scale', 'Position Y', 'Camera distance'], array_column($advice['rows'], 'setting'));

        return [...$advice, 'scale' => $advice['rows'][0], 'position' => $advice['rows'][1], 'camera' => $advice['rows'][2]];
    }

    private function target(string $preset): float
    {
        return config("vehicle_3d.calibration.display_lengths.{$preset}");
    }

    private function assertNothingSuggested(array $advice, string $reason): void
    {
        $this->assertSame([null, null, null], array_column($advice['rows'], 'suggested'));
        $this->assertStringContainsString($reason, $advice['scale']['why']);
    }

    // ------------------------------------------------------------- the config

    public function test_every_preset_has_the_approved_target_and_the_presets_are_unchanged(): void
    {
        $this->assertEquals(['coupe' => 4.7, 'low_car' => 4.5, 'sedan' => 4.8, 'suv' => 5.0, 'pickup' => 5.6], config('vehicle_3d.calibration.display_lengths'));
        $this->assertSame(array_keys(config('vehicle_3d.presets')), array_keys(config('vehicle_3d.calibration.display_lengths')));

        foreach (config('vehicle_3d.presets') as $preset) {
            $this->assertSame(1, $preset['scale']);
            $this->assertSame([0, 0.2, 0], $preset['position']); // not the plinth's 0.21
        }
    }

    // ---------------------------------------------------------------- scale

    public function test_the_scale_is_the_preset_target_divided_by_the_length_in_the_file(): void
    {
        foreach ([
            [self::DBS, 'coupe', '0.267'],
            [self::CONTINENTAL, 'coupe', '38.47'],
            [self::BMW, 'sedan', '0.064'],
            [self::VIPER, 'low_car', '99.069'],
            [self::DB12, 'coupe', '99.45'],
        ] as [$size, $preset, $expected]) {
            $advice = $this->advise($size, $preset);

            $this->assertSame($expected, $advice['scale']['suggested']);
            $this->assertEqualsWithDelta($this->target($preset) / $size[2], (float) $expected, 0.0005);
            $this->assertEqualsWithDelta($this->target($preset), (float) $expected * $size[2], 0.05);
        }
    }

    public function test_the_target_comes_from_the_preset_configuration(): void
    {
        $this->assertSame('0.256', $this->advise(self::DBS, 'low_car')['scale']['suggested']);

        config(['vehicle_3d.calibration.display_lengths.coupe' => 9.4]);
        $this->assertSame('0.534', $this->advise(self::DBS, 'coupe')['scale']['suggested']);

        config(['vehicle_3d.calibration.display_lengths.coupe' => null]);
        $this->assertNothingSuggested($this->advise(self::DBS, 'coupe'), 'no target length');
    }

    public function test_the_saved_scale_never_changes_the_suggestion(): void
    {
        foreach ([self::DBS, self::CONTINENTAL] as $size) {
            $expected = $this->advise($size)['scale']['suggested'];

            foreach ([0.01, 0.064, 1, 100, (float) $expected] as $saved) {
                $advice = $this->advise($size, 'coupe', ['scale' => $saved]);
                $this->assertSame($expected, $advice['scale']['suggested'], "saved scale {$saved}");
                $this->assertSame('0.21', $advice['position']['suggested']);
                $this->assertSame('Leave empty (8.8)', $advice['camera']['suggested']);
            }
        }
    }

    public function test_a_suggestion_replaces_the_saved_scale_and_is_stable_once_entered(): void
    {
        $why = $this->advise(self::DBS, 'coupe', ['scale' => 100])['scale']['why'];
        $this->assertStringContainsString('Replace 100 with 0.267; do not multiply them.', $why);
        $this->assertStringNotContainsString('×', $why);

        // Entered exactly as suggested, the framing uses that value alone …
        $framing = $this->framing('coupe', ['scale' => 0.267]);
        $this->assertSame(0.267, $framing['scale']);
        $this->assertEqualsWithDelta($this->target('coupe'), $framing['scale'] * self::DBS[2], 0.01);

        // … and checking again changes nothing.
        $again = $this->advise(self::DBS, 'coupe', ['scale' => 0.267, 'position_y' => 0.21]);
        $this->assertSame('0.267', $again['scale']['suggested']);
        $this->assertStringContainsString('Already in use; nothing to change.', $again['scale']['why']);
        $this->assertStringContainsString('Already in use; nothing to change.', $again['position']['why']);
        $this->assertStringContainsString('Already in use; nothing to change.', $again['camera']['why']);
    }

    public function test_a_current_length_near_the_target_is_optional_to_change(): void
    {
        $this->assertStringContainsString('Optional', $this->advise(self::VIPER, 'low_car', ['scale' => 100])['scale']['why']); // 4.54 of 4.5
        $this->assertStringContainsString('Optional', $this->advise(self::DB12, 'coupe', ['scale' => 100])['scale']['why']);
        $this->assertStringNotContainsString('Optional', $this->advise(self::CONTINENTAL, 'coupe', ['scale' => 100])['scale']['why']); // 12.2 of 4.7
        $this->assertStringNotContainsString('Optional', $this->advise(self::DBS, 'coupe', ['scale' => 100])['scale']['why']);
    }

    public function test_rounding_is_stated(): void
    {
        $this->assertStringContainsString('Rounded to three decimals', $this->advise([30, 20, 68], 'coupe')['scale']['why']); // 0.06912 -> 0.069
        $this->assertStringNotContainsString('Rounded', $this->advise(self::CONTINENTAL)['scale']['why']);
    }

    public function test_a_scale_outside_the_form_is_explained_and_never_clamped(): void
    {
        foreach ([[[2000, 1300, 4700], '0.001'], [[0.0187, 0.0122, 0.04], '117.5']] as [$size, $needed]) {
            $advice = $this->advise($size);

            $this->assertNothingSuggested($advice, "would need a scale of {$needed}, but the form accepts only 0.01 to 100. The value was not adjusted");
        }

        // The limits are the form's own.
        $accepts = fn ($scale) => Validator::make(['preset' => 'coupe', 'scale' => $scale], (new FramingRequest)->rules())->passes();
        $this->assertTrue($accepts(0.01) && $accepts(100));
        $this->assertFalse($accepts(0.009) || $accepts(100.001));
        $this->assertSame('100', $this->advise([0.0187, 0.0122, 0.047])['scale']['suggested']); // exactly the limit
        $this->assertSame('0.01', $this->advise([187, 122, 470])['scale']['suggested']);
    }

    public function test_every_suggested_value_can_be_entered_in_the_form(): void
    {
        foreach ([[self::DBS, 'coupe'], [self::CONTINENTAL, 'coupe'], [self::BMW, 'sedan'], [self::VIPER, 'low_car']] as [$size, $preset]) {
            $advice = $this->advise($size, $preset);

            $this->assertTrue(Validator::make(
                ['preset' => $preset, 'scale' => $advice['scale']['suggested'], 'position_y' => $advice['position']['suggested']],
                (new FramingRequest)->rules(),
            )->passes());
        }
    }

    // ----------------------------------------------- when nothing is suggested

    public function test_nothing_is_suggested_when_the_length_is_uncertain(): void
    {
        $this->assertNothingSuggested($this->advise([2, 5, 4.5]), 'taller than it is long');
        $this->assertNothingSuggested($this->advise([4.5, 1.3, 4.5]), 'about equally long');
        $this->assertNothingSuggested($this->advise([2, 4.49, 4.5]), 'about equally long');
        $this->assertNothingSuggested($this->advise([4, 1.3, 4.7]), 'The width is 0.85 of the length');
        $this->assertNothingSuggested($this->advise([1, 1.3, 4.7]), 'The width is 0.21 of the length');
        $this->assertNothingSuggested($this->advise([2, 3, 4.7]), 'The height is 0.64 of the length');
        $this->assertNothingSuggested($this->advise([2, 0, 4.7], 'coupe', [], ['flat' => 'medium']), 'The height is 0 of the length');
        foreach (['rotation_x', 'rotation_z'] as $field) {
            $this->assertNothingSuggested($this->advise(self::DBS, 'coupe', [$field => -90]), 'Rotation X or Z is in use');
            $this->assertSame('0.267', $this->advise(self::DBS, 'coupe', [$field => 360])['scale']['suggested']); // a full turn
        }
    }

    public function test_low_confidence_gives_reasons_but_no_numbers(): void
    {
        foreach (['outliers', 'skinned_instancing'] as $code) {
            $advice = $this->advise(self::DBS, 'coupe', [], [$code => 'low']);

            $this->assertNothingSuggested($advice, 'low confidence');
            $this->assertSame(["Note about {$code}."], $advice['notes']);
            $this->assertStringNotContainsString('0.267', json_encode($advice));
        }
    }

    public function test_medium_confidence_keeps_the_scale_and_shows_the_notes(): void
    {
        $advice = $this->advise(self::DBS, 'coupe', [], ['multiple_scenes' => 'medium']);

        $this->assertSame('0.267', $advice['scale']['suggested']);
        $this->assertSame('0.21', $advice['position']['suggested']);
        $this->assertSame(['Note about multiple_scenes.'], $advice['notes']);
    }

    // ------------------------------------------------------------ orientation

    public function test_the_front_is_never_guessed(): void
    {
        $sideways = $this->advise([17.5868607, 4.74329996, 8.00844002]); // the DBS, lengthways along X
        $this->assertSame('0.267', $sideways['scale']['suggested']);
        $this->assertStringContainsString('may need a quarter turn. Which end is the front cannot be told', $sideways['notes'][0]);

        // No rotation is ever suggested, and turning the vehicle does not change its scale.
        foreach ([0, 90, 180, 37.5] as $rotation) {
            $advice = $this->advise(self::DBS, 'coupe', ['rotation_y' => $rotation]);
            $this->assertSame('0.267', $advice['scale']['suggested']);
            $this->assertSame([], $advice['notes']);
        }
    }

    // -------------------------------------------------------------- grounding

    public function test_the_plinth_height_is_only_suggested_with_a_scale_and_without_placement_doubts(): void
    {
        $this->assertSame('0.21', $this->advise(self::DBS)['position']['suggested']);
        $this->assertSame('0.2', $this->advise(self::DBS)['position']['current']); // the preset, unchanged
        $this->assertStringContainsString('Approximately', $this->advise(self::DBS)['position']['why']);

        foreach (['skins' => 'info', 'morph_targets' => 'info', 'unused_vertices' => 'medium', 'invalid_unused_vertices' => 'medium', 'missing_vertices' => 'medium'] as $code => $level) {
            $advice = $this->advise(self::DBS, 'coupe', [], [$code => $level]);
            $this->assertSame('0.267', $advice['scale']['suggested']);
            $this->assertNull($advice['position']['suggested']);
            $this->assertStringContainsString('judged by eye', $advice['position']['why']);
        }
        $this->assertSame('0.21', $this->advise(self::DBS, 'coupe', [], ['animations' => 'info', 'gpu_instancing' => 'info'])['position']['suggested']);
    }

    // ----------------------------------------------------------------- camera

    public function test_the_camera_check_finds_the_vehicles_whose_camera_is_inside(): void
    {
        $inside = 'the camera enters the model';

        $this->assertStringContainsString($inside, $this->advise(self::DBS, 'coupe', ['scale' => 100, 'camera_distance' => 1])['camera']['current']);
        $this->assertStringContainsString($inside, $this->advise(self::CONTINENTAL, 'coupe', ['scale' => 100])['camera']['current']);
        $this->assertStringContainsString($inside, $this->advise(self::DBS, 'coupe', ['scale' => 0.267, 'camera_distance' => 1])['camera']['current']); // the distance alone
        $this->assertStringContainsString('(nearest 2)', $this->advise(self::VIPER, 'low_car', ['scale' => 100])['camera']['current']);
        $this->assertStringContainsString('(nearest 2.3)', $this->advise(self::BMW, 'sedan', ['scale' => 0.064])['camera']['current']);

        foreach ([[self::DBS, 'coupe', '8.8'], [self::CONTINENTAL, 'coupe', '8.8'], [self::BMW, 'sedan', '9.3'], [self::VIPER, 'low_car', '8.4']] as [$size, $preset, $usual]) {
            $this->assertSame("Leave empty ({$usual})", $this->advise($size, $preset)['camera']['suggested']);
        }
    }

    public function test_a_larger_camera_distance_is_suggested_only_when_the_preset_is_too_close(): void
    {
        config(['vehicle_3d.presets.coupe.camera_distance' => 3]);
        $camera = $this->advise(self::DBS)['camera'];
        $this->assertMatchesRegularExpression('/^\d+(\.\d)?$/', $camera['suggested']);
        $this->assertGreaterThan(3, (float) $camera['suggested']);
        $this->assertLessThan(8.8, (float) $camera['suggested']);
        $this->assertStringContainsString("the preset's 3 would bring the camera too close", $camera['why']);

        config(['vehicle_3d.calibration.camera_clearance' => 1000]);
        $camera = $this->advise(self::DBS)['camera'];
        $this->assertNull($camera['suggested']);
        $this->assertStringContainsString('No distance up to 60', $camera['why']);
    }

    public function test_the_camera_check_uses_the_turned_and_moved_vehicle(): void
    {
        $nearest = fn (array $overrides) => $this->advise(self::DBS, 'coupe', ['scale' => 0.267, ...$overrides])['camera']['current'];

        $this->assertNotSame($nearest([]), $nearest(['rotation_y' => 90]));
        $this->assertSame($nearest([]), $nearest(['rotation_y' => 180])); // a box looks the same from behind
        $this->assertStringContainsString('enters the model', $nearest(['position_x' => 4]));
    }

    public function test_the_calculation_uses_no_database_query(): void
    {
        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });

        $this->advise(self::DBS, 'coupe', ['scale' => 100]);

        $this->assertSame(0, $queries);
    }
}
