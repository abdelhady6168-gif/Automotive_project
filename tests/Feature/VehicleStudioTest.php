<?php

namespace Tests\Feature;

use App\Models\Vehicle;
use App\Services\Vehicle3DService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

/**
 * The eight-scene 3D studio on the vehicle pages
 * (concept: src/components/three/Vehicle3DExperience.tsx, src/data/vehicle3D.ts).
 */
class VehicleStudioTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    /** An existing model file, used only to test an enabled model; it is never modified. */
    private const EXISTING_MODEL = 'models/jesko/koenigsegg-jesko-attack.glb';

    /** The studio data the page passes to the script (decoded from its JSON block). */
    private function studioJson(string $html): array
    {
        $this->assertSame(1, preg_match('#<script type="application/json" data-studio-config>(.*?)</script>#s', $html, $match));

        return json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_every_vehicle_except_the_jesko_has_a_studio_entry(): void
    {
        $slugs = Vehicle::where('has_3d_experience', false)->pluck('slug')->sort()->values()->all();
        $configured = collect(config('vehicle_3d.vehicles'))->keys()->sort()->values()->all();

        $this->assertSame($slugs, $configured);
        $this->assertCount(32, $configured);
    }

    public function test_each_entry_has_its_own_model_path_a_valid_preset_and_loading_disabled(): void
    {
        $presets = array_keys(config('vehicle_3d.presets'));

        foreach (config('vehicle_3d.vehicles') as $slug => $entry) {
            $this->assertContains($entry['preset'], $presets, $slug);
            $this->assertSame("models/vehicles/{$slug}.glb", $entry['model']);
            $this->assertFalse($entry['enabled'], "{$slug}: no real model is installed yet");
        }
    }

    public function test_the_studio_appears_after_the_hero_on_every_vehicle_page(): void
    {
        foreach (Vehicle::with('manufacturer')->where('has_3d_experience', false)->get() as $vehicle) {
            $this->get(route('vehicles.show', $vehicle))
                ->assertOk()
                ->assertSeeInOrder([
                    '</h1>',
                    'class="relative h-[800svh] bg-black"',
                    'aria-label="'.e($vehicle->manufacturer->name.' '.$vehicle->model).' eight-scene 3D study"',
                    'A machine with a',
                ], false);
        }
    }

    public function test_a_disabled_model_shows_the_reserved_notice_and_is_never_requested(): void
    {
        $html = $this->get(route('vehicles.show', 'aston-martin-db12'))
            ->assertSee('3D model reserved')
            ->assertSee('No approved<!-- --> <!-- -->DB12<!-- --> model is installed; no substitute is shown.', false)
            ->assertSee('/models/vehicles/aston-martin-db12.glb')
            ->getContent();

        $studio = $this->studioJson($html);
        $this->assertFalse($studio['modelAvailable']);
        $this->assertNull($studio['modelUrl']);
    }

    public function test_an_enabled_model_without_its_file_stays_reserved(): void
    {
        Config::set('vehicle_3d.vehicles.bmw-m5.enabled', true); // the file does not exist yet

        $html = $this->get(route('vehicles.show', 'bmw-m5'))->assertSee('3D model reserved')->getContent();

        $this->assertNull($this->studioJson($html)['modelUrl']);
    }

    public function test_an_enabled_model_with_its_file_is_passed_to_the_script(): void
    {
        $this->assertFileExists(public_path(self::EXISTING_MODEL));
        Config::set('vehicle_3d.vehicles.bmw-m5.model', self::EXISTING_MODEL);
        Config::set('vehicle_3d.vehicles.bmw-m5.enabled', true);

        $html = $this->get(route('vehicles.show', 'bmw-m5'))->assertDontSee('3D model reserved')->getContent();
        $studio = $this->studioJson($html);

        $this->assertTrue($studio['modelAvailable']);
        $this->assertSame(asset(self::EXISTING_MODEL), $studio['modelUrl']);
    }

    public function test_framing_comes_from_the_preset_with_per_vehicle_overrides(): void
    {
        $vehicle = Vehicle::with('manufacturer')->where('slug', 'ford-f150-raptor')->firstOrFail();
        $service = app(Vehicle3DService::class);

        // The pickup preset, as in the concept.
        $this->assertSame([
            'scale' => 1.0, 'position' => [0.0, 0.2, 0.0], 'rotation' => [0.0, 0.0, 0.0],
            'cameraDistance' => 11.5, 'cameraHeight' => 2.8, 'targetHeight' => 1.0, 'fieldOfView' => 45.0,
        ], $service->studioFor($vehicle)['framing']);

        // Each vehicle can adjust its own scale, rotation, position and camera.
        Config::set('vehicle_3d.vehicles.ford-f150-raptor', [
            ...config('vehicle_3d.vehicles.ford-f150-raptor'),
            'scale' => 0.98, 'rotation' => [0, 180, 0], 'position' => [0, 0.21, 0.1], 'camera_distance' => 12,
        ]);
        $framing = $service->studioFor($vehicle)['framing'];

        $this->assertSame(0.98, $framing['scale']);
        $this->assertSame([0.0, 180.0, 0.0], $framing['rotation']);
        $this->assertSame([0.0, 0.21, 0.1], $framing['position']);
        $this->assertSame(12.0, $framing['cameraDistance']);
        $this->assertSame(2.8, $framing['cameraHeight']); // not overridden: still the preset value
    }

    public function test_the_eight_captions_come_from_the_database_in_the_concept_order(): void
    {
        $vehicle = Vehicle::with('manufacturer')->where('slug', 'porsche-911-gt3-rs')->firstOrFail();

        $html = $this->get(route('vehicles.show', $vehicle))
            // The first scene is rendered by Blade.
            ->assertSee('data-scene-number>01<!-- --> / 08</div>', false)
            ->assertSee('data-scene-title>The Reveal</h2>', false)
            ->assertSee('data-scene-stat>'.e($vehicle->model).'</p>', false)
            ->getContent();

        $this->assertSame([
            ['title' => 'The Reveal', 'copy' => $vehicle->descriptor, 'stat' => $vehicle->model],
            ['title' => 'Front Design', 'copy' => 'A frontal study shaped by identity, cooling and proportion.', 'stat' => $vehicle->power],
            ['title' => 'Three-Quarter', 'copy' => $vehicle->design_text, 'stat' => $vehicle->generation],
            ['title' => 'Side Profile', 'copy' => 'Architecture, wheelbase and stance read in one continuous line.', 'stat' => $vehicle->drivetrain],
            ['title' => 'Rear Reveal', 'copy' => 'The final surfaces resolve stability, presence and visual width.', 'stat' => $vehicle->top_speed],
            ['title' => 'Engineering', 'copy' => $vehicle->engineering_text, 'stat' => $vehicle->powertrain],
            ['title' => 'Interior Study', 'copy' => $vehicle->interior_text, 'stat' => $vehicle->transmission],
            ['title' => 'Final Form', 'copy' => $vehicle->headline, 'stat' => 'Porsche 911 GT3 RS'],
        ], $this->studioJson($html)['scenes']);
    }

    public function test_the_studio_data_on_the_page_matches_the_service(): void
    {
        $vehicle = Vehicle::with('manufacturer')->where('slug', 'range-rover')->firstOrFail();

        $html = $this->get(route('vehicles.show', $vehicle))->getContent();

        // assertEquals: JSON writes a whole float such as 44.0 as 44.
        $this->assertEquals(app(Vehicle3DService::class)->studioFor($vehicle), $this->studioJson($html));
    }

    public function test_a_vehicle_without_a_studio_entry_shows_the_reserved_studio(): void
    {
        // Stage 7C-2: a vehicle created in the Admin Panel has no entry in
        // config/vehicle_3d.php yet. It gets the default entry (coupe framing,
        // loading off), so its page shows "3D model reserved" like the others.
        Config::set('vehicle_3d.vehicles', collect(config('vehicle_3d.vehicles'))->except('bmw-m5')->all());

        $html = $this->get(route('vehicles.show', 'bmw-m5'))
            ->assertOk()
            ->assertSee('M5 eight-scene 3D study')
            ->assertSee('3D model reserved')
            ->assertSee('/models/vehicles/bmw-m5.glb')
            ->assertSee('A machine with a')
            ->getContent();

        $studio = $this->studioJson($html);
        $this->assertNull($studio['modelUrl']); // nothing is ever requested
        $this->assertSame(8.8, (float) $studio['framing']['cameraDistance']); // the coupe preset
    }

    public function test_the_preparing_message_is_hidden_until_the_script_starts(): void
    {
        $this->get(route('vehicles.show', 'aston-martin-db12'))
            ->assertSee('data-studio-preparing hidden>', false)
            ->assertSee('Preparing 3D studio');
    }
}
