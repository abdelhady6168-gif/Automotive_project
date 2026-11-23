<?php

namespace Tests\Feature;

use App\Models\Vehicle;
use App\Models\VehicleExperience;
use Database\Seeders\VehicleExperienceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * The Jesko's dedicated experience page, /vehicles/koenigsegg-jesko
 * (concept: src/pages/JeskoPage.tsx and src/components/three/JeskoExperience.tsx).
 */
class JeskoPageTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private const MODEL = 'models/jesko/koenigsegg-jesko-attack.glb';

    /** SHA-256 of the optimised model as delivered; the application must never change it. */
    private const MODEL_SHA256 = '290bca8a08a540649325a9f1917272b1906fa65aaec325213c1421841ac95b7a';

    private function jesko(): Vehicle
    {
        return Vehicle::with('experience')->where('slug', 'koenigsegg-jesko')->firstOrFail();
    }

    private function page(): string
    {
        return $this->get(route('vehicles.show', 'koenigsegg-jesko'))->assertOk()->getContent();
    }

    /** The data the page passes to the 3D script. */
    private function experienceJson(string $html): array
    {
        $this->assertSame(1, preg_match('#<script type="application/json" data-studio-config>(.*?)</script>#s', $html, $match));

        return json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
    }

    /** The content of the seed file, used to test the validation rules. */
    private function seedData(): array
    {
        return (require database_path('seeders/data/vehicle_experiences.php'))['koenigsegg-jesko'];
    }

    public function test_the_sections_appear_in_the_concept_order(): void
    {
        $this->get(route('vehicles.show', 'koenigsegg-jesko'))
            ->assertOk()
            ->assertSeeInOrder([
                'Vehicle experience / 13', 'Jesko.', 'Authenticity disclosure',
                'Jesko eight-scene scroll study',
                'The brief', 'Named for a', 'legacy.',
                'Technical record', 'Numbers with', 'purpose.',
                '11 / Exterior photography',
                '12 / Inside the machine',
                'Related / Koenigsegg', 'Return to luxury collection',
            ]);
    }

    public function test_the_hero_shows_the_content_from_the_database(): void
    {
        $this->get(route('vehicles.show', 'koenigsegg-jesko'))
            ->assertSee('<h1 class="display-title mt-8">Jesko.</h1>', false)
            ->assertSee('A megacar conceived to erase the boundary between mechanical possibility and imagination.')
            ->assertSeeInOrder(['Power', '1,600 HP', 'Transmission', '9-speed', 'Origin', 'Ängelholm'])
            ->assertSee('It is a digital model for visual study, not factory CAD data');
    }

    public function test_the_page_follows_edits_to_the_experience_content(): void
    {
        // What the Admin Panel will do later: change the row, and the page follows.
        $this->jesko()->experience->update(['tagline' => 'An edited tagline.', 'brief_title_emphasis' => 'heritage.']);

        $this->get(route('vehicles.show', 'koenigsegg-jesko'))
            ->assertSee('An edited tagline.')
            ->assertSee('heritage.')
            ->assertDontSee('A megacar conceived');
    }

    public function test_the_experience_section_starts_with_the_first_scene_and_lists_all_eight(): void
    {
        $html = $this->page();

        $this->assertStringContainsString('data-vehicle-studio="jesko"', $html);
        $this->assertStringContainsString('data-scene-number>01<!-- --> / 08</div>', $html);
        $this->assertStringContainsString('data-scene-title>The Reveal</h2>', $html);
        $this->assertStringContainsString('data-scene-stat>1,600 HP</p>', $html);

        $scenes = $this->experienceJson($html)['scenes'];
        $this->assertCount(8, $scenes);
        $this->assertSame($this->jesko()->experience->scenes, $scenes);
        $this->assertSame(
            ['The Reveal', 'Front Design', 'Three-Quarter', 'Side Profile', 'Rear Reveal', 'Engineering', 'Interior Study', 'Final Form'],
            array_column($scenes, 'title'),
        );
    }

    public function test_the_existing_model_is_passed_to_the_script_with_a_loading_state(): void
    {
        $html = $this->page();
        $data = $this->experienceJson($html);

        $this->assertTrue($data['modelAvailable']);
        $this->assertSame(asset(self::MODEL), $data['modelUrl']);
        $this->assertStringContainsString('<p class="tech-label text-red">3D asset status</p>', $html);
        $this->assertStringContainsString('data-model-status-text>Loading Jesko Attack model… 0%</p>', $html);
        $this->assertStringNotContainsString('3D model reserved', $html); // that notice is for the shared studio
    }

    public function test_without_its_model_file_the_page_shows_the_error_message_and_requests_nothing(): void
    {
        Config::set('vehicle_3d.experiences.koenigsegg-jesko.model', 'models/jesko/missing.glb');

        $html = $this->page();

        $this->assertNull($this->experienceJson($html)['modelUrl']);
        $this->assertStringContainsString(
            'data-model-status-text>The Jesko Attack model could not be loaded. The studio and camera sequence remain available.</p>',
            $html,
        );
    }

    public function test_a_disabled_model_is_not_loaded(): void
    {
        Config::set('vehicle_3d.experiences.koenigsegg-jesko.enabled', false);

        $this->assertNull($this->experienceJson($this->page())['modelUrl']);
    }

    public function test_the_model_file_is_unchanged(): void
    {
        $this->assertFileExists(public_path(self::MODEL));
        $this->assertSame(self::MODEL_SHA256, hash_file('sha256', public_path(self::MODEL)));
    }

    public function test_the_technical_record_lists_the_six_specifications(): void
    {
        $this->get(route('vehicles.show', 'koenigsegg-jesko'))->assertSeeInOrder([
            '0<!-- -->1', 'Engine', '5.0-litre twin-turbo V8',
            '0<!-- -->2', 'Output', '1,600 hp on E85',
            '0<!-- -->3', 'Transmission', '9-speed Light Speed Transmission',
            '0<!-- -->4', 'Redline', '8,500 rpm',
            '0<!-- -->5', 'Dry weight', '1,320 kg',
            '0<!-- -->6', 'Downforce', 'Up to 1,400 kg',
        ], false);
    }

    public function test_the_exterior_photographs_and_the_interior_notice(): void
    {
        $exterior = $this->jesko()->exteriorImages()->get();
        $this->assertCount(4, $exterior);

        $response = $this->get(route('vehicles.show', 'koenigsegg-jesko'));
        $response->assertSeeInOrder($exterior->map(fn ($image) => 'src="'.asset($image->path).'"')->all(), false)
            ->assertSee('class="group relative overflow-hidden bg-black min-h-[52vw] md:col-span-2 md:min-h-[720px]"', false)
            ->assertSee(e($exterior[0]->creator), false)
            ->assertSee('Exact <!-- -->Jesko Attack<!-- --> <!-- -->interior<!-- --> required.', false);
    }

    public function test_related_vehicles_link_to_their_pages_with_their_editorial_text(): void
    {
        $this->get(route('vehicles.show', 'koenigsegg-jesko'))
            ->assertSeeInOrder([
                'href="'.route('vehicles.show', 'koenigsegg-regera').'"', '0<!-- -->1<!-- --> / Vehicle experience', 'Regera',
                'A direct-drive hybrid grand tourer that rejected the conventional gearbox.',
                'href="'.route('vehicles.show', 'koenigsegg-gemera').'"', '0<!-- -->2<!-- --> / Vehicle experience', 'Gemera',
                'A four-seat megacar that reconsiders performance, packaging and usability.',
                'href="'.route('categories.show', 'luxury').'">Return to luxury collection</a>',
            ], false);
    }

    public function test_without_its_content_the_jesko_shows_the_road_closed_page(): void
    {
        $this->jesko()->experience->delete();

        $this->get(route('vehicles.show', 'koenigsegg-jesko'))
            ->assertNotFound()
            ->assertSee('This chapter has not entered the exhibition.');
    }

    public function test_the_seed_content_passes_the_validation_rules(): void
    {
        $this->assertTrue(Validator::make($this->seedData(), VehicleExperience::rules())->passes());
    }

    public function test_the_validation_rules_reject_malformed_lists(): void
    {
        $data = $this->seedData();
        $cases = [
            'scenes' => [...$data, 'scenes' => array_slice($data['scenes'], 0, 7)],              // the camera path needs 8
            'scenes.0.stat' => [...$data, 'scenes' => [['title' => 'A', 'copy' => 'B'], ...array_slice($data['scenes'], 1)]],
            'hero_facts' => [...$data, 'hero_facts' => array_slice($data['hero_facts'], 0, 2)],    // the design has 3 columns
            'specifications' => [...$data, 'specifications' => []],
            'related.0.slug' => [...$data, 'related' => [['slug' => 'no-such-car', 'text' => 'X']]],
        ];

        foreach ($cases as $field => $invalid) {
            $validator = Validator::make($invalid, VehicleExperience::rules());
            $this->assertTrue($validator->fails(), "{$field} should be rejected");
            $this->assertArrayHasKey($field, $validator->errors()->toArray());
        }
    }

    public function test_seeding_twice_keeps_one_experience_and_deleting_the_vehicle_removes_it(): void
    {
        $this->seed(VehicleExperienceSeeder::class);
        $this->assertSame(1, VehicleExperience::count());

        $jesko = $this->jesko();
        $jesko->images()->delete();
        $jesko->delete();
        $this->assertSame(0, VehicleExperience::count()); // cascadeOnDelete
    }
}
