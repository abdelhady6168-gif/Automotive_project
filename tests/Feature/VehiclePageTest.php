<?php

namespace Tests\Feature;

use App\Enums\VehicleTone;
use App\Models\Vehicle;
use App\Models\VehicleImage;
use App\Services\VehicleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Vehicle pages, /vehicles/{slug} (concept: src/pages/VehiclePage.tsx).
 * One reusable page for every vehicle except the Jesko (its own experience page, Stage 6C).
 */
class VehiclePageTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function vehicle(string $slug): Vehicle
    {
        return Vehicle::with('manufacturer')->where('slug', $slug)->firstOrFail();
    }

    private function page(string $slug): string
    {
        return $this->get(route('vehicles.show', $slug))->assertOk()->getContent();
    }

    /** The src paths of the vehicle photographs on a page, in page order. */
    private function photoPaths(string $html): array
    {
        preg_match_all('#<figure class="group relative overflow-hidden bg-black[^"]*" data-image-figure>\s*<img src="'.preg_quote(url('/'), '#').'/([^"]+)"#', $html, $matches);

        return $matches[1];
    }

    public function test_every_vehicle_except_the_jesko_has_a_working_page(): void
    {
        foreach (Vehicle::with('manufacturer')->where('has_3d_experience', false)->get() as $vehicle) {
            $this->get(route('vehicles.show', $vehicle))
                ->assertOk()
                ->assertSee(e($vehicle->model), false)
                ->assertSee(e($vehicle->manufacturer->name).'<!-- --> / <!-- -->'.e($vehicle->generation), false);
        }
        $this->assertSame(32, Vehicle::where('has_3d_experience', false)->count());
    }

    public function test_the_hero_shows_the_vehicle_data(): void
    {
        $this->get(route('vehicles.show', 'aston-martin-db12'))
            ->assertSeeInOrder([
                'Aston Martin<!-- --> / <!-- -->2024–present', '>DB12</h1>',
                'The grand tourer, made super.',
                'Power', '671 HP', '0–60', '3.5 S', 'V Max', '202 MPH',
            ], false);
    }

    public function test_the_hero_photograph_is_the_background_of_the_opening_screen(): void
    {
        // Stage 7C-4: the shared figure component adds `relative`, which used to win
        // over `absolute` and pushed the title below the photograph. The hero forces
        // absolute positioning and keeps the photo credit above its gradients.
        $html = $this->page('aston-martin-db12');

        $this->assertStringContainsString(
            '<figure class="group relative overflow-hidden bg-black absolute! inset-0 h-full [&>figcaption]:z-10" data-image-figure>',
            $html,
        );
        // Only the hero is changed: the design photographs keep their own classes.
        $this->assertStringContainsString('<figure class="group relative overflow-hidden bg-black min-h-[54vw] md:min-h-[680px]" data-image-figure>', $html);
        // Twice: the hero figure and its "image unavailable" fallback template, which reuses its classes.
        $this->assertSame(2, substr_count($html, 'absolute!'));
    }

    public function test_the_sections_appear_in_the_concept_order(): void
    {
        $this->get(route('vehicles.show', 'bmw-m4-csl'))
            ->assertSeeInOrder([
                'A machine with a', 'clear idea.',
                '02 / Design + engineering', 'Form follows', 'Exterior design', 'Engineering',
                'Technical record', 'Performance,', 'measured.',
                'Interior experience',
                '05 / Exterior gallery',
                '07 / Continue exploring', 'Related', 'machines.',
            ]);
    }

    public function test_each_tone_sets_its_background_typeface_and_label(): void
    {
        foreach (VehicleTone::cases() as $tone) {
            $vehicle = Vehicle::where('tone', $tone->value)->where('has_3d_experience', false)->firstOrFail();

            $this->get(route('vehicles.show', $vehicle))
                ->assertSee('<section class="'.$tone->surfaceClass().' py-28 md:py-40">', false)
                ->assertSee('tracking-[-.05em] '.$tone->titleClass().'">', false)
                ->assertSee($tone->label());
        }
    }

    public function test_the_technical_record_lists_seven_values_from_the_database(): void
    {
        $vehicle = $this->vehicle('ford-f150-raptor');

        $this->get(route('vehicles.show', $vehicle))->assertSeeInOrder([
            '01', 'Powertrain', $vehicle->powertrain,
            '02', 'Power', $vehicle->power,
            '03', 'Torque', $vehicle->torque,
            '04', '0–60 MPH', $vehicle->acceleration,
            '05', 'Top speed', $vehicle->top_speed,
            '06', 'Transmission', $vehicle->transmission,
            '07', 'Drivetrain', $vehicle->drivetrain,
        ]);
    }

    public function test_photographs_appear_in_the_concept_positions_and_order(): void
    {
        // Four exterior photographs: hero, two design photographs, one gallery photograph.
        $vehicle = $this->vehicle('aston-martin-db12');
        $exterior = $vehicle->exteriorImages()->pluck('path')->all();
        $this->assertCount(4, $exterior);

        $html = $this->page('aston-martin-db12');

        $this->assertSame($exterior, $this->photoPaths($html));
        $this->assertStringContainsString('loading="eager" fetchpriority="high"', $html); // hero loads first
        $this->assertSame(3, substr_count($html, 'loading="lazy"'));
    }

    public function test_the_interior_photograph_is_used_when_there_is_one(): void
    {
        $interior = $this->vehicle('koenigsegg-regera')->interiorImages()->first();

        $this->get(route('vehicles.show', 'koenigsegg-regera'))
            ->assertSee('src="'.asset($interior->path).'"', false)
            ->assertDontSee('Photography acquisition pending');
    }

    public function test_missing_interior_photography_shows_the_notice(): void
    {
        $this->get(route('vehicles.show', 'bmw-m5'))
            ->assertSee('Photography acquisition pending')
            ->assertSee('Exact <!-- -->M5<!-- --> <!-- -->interior<!-- --> required.', false)
            ->assertDontSee('06 / Interior gallery');
    }

    public function test_missing_exterior_photography_is_never_replaced(): void
    {
        $vehicle = $this->vehicle('bmw-m5');
        $vehicle->images()->delete();

        $this->get(route('vehicles.show', $vehicle))
            ->assertOk()
            ->assertSee('Exterior hero photography pending authenticity review')
            ->assertSee('Exact <!-- -->M5<!-- --> <!-- -->exterior<!-- --> required.', false)
            ->assertDontSee('05 / Exterior gallery')
            ->assertDontSee('data-image-figure', false);
    }

    public function test_galleries_are_left_out_when_there_are_no_extra_photographs(): void
    {
        // Gemera: two exterior photographs (hero + one design photograph).
        $this->get(route('vehicles.show', 'koenigsegg-gemera'))
            ->assertDontSee('05 / Exterior gallery')
            ->assertDontSee('06 / Interior gallery')
            ->assertDontSee('md:grid-cols-[1.35fr_.65fr]', false); // a single design photograph spans the width
    }

    public function test_photo_credits_show_the_real_source(): void
    {
        $unsplash = VehicleImage::with('vehicle')->where('source_name', 'Unsplash')->firstOrFail();
        $commons = VehicleImage::with('vehicle')->where('source_name', 'Wikimedia Commons')->firstOrFail();

        foreach ([$unsplash, $commons] as $image) {
            $this->get(route('vehicles.show', $image->vehicle))
                ->assertSee(e($image->creator), false)
                ->assertSee('href="'.e($image->source_url).'" target="_blank" rel="noreferrer"', false)
                ->assertSee(e($image->license).'<!-- --> / '.$image->source_name.'</a>', false);
        }

        // An Unsplash photograph is never credited to Wikimedia Commons.
        $this->get(route('vehicles.show', $unsplash->vehicle))
            ->assertDontSee(e($unsplash->license).'<!-- --> / Wikimedia Commons', false);
    }

    public function test_every_photograph_has_a_fallback_for_a_failed_load(): void
    {
        $html = $this->page('aston-martin-db12');

        $this->assertSame(substr_count($html, 'data-image-figure'), substr_count($html, '<template data-image-fallback>'));
        $this->assertStringContainsString('Source image unavailable', $html);
    }

    public function test_related_vehicles_follow_the_vehicle_service(): void
    {
        $vehicle = $this->vehicle('porsche-911-carrera');
        $related = app(VehicleService::class)->relatedTo($vehicle, 3);

        $response = $this->get(route('vehicles.show', $vehicle));
        foreach ($related as $item) {
            $response->assertSee('href="'.route('vehicles.show', $item).'" class="group min-h-72', false);
        }
        $response->assertSeeInOrder($related->pluck('model')->all())
            ->assertSee('href="'.route('categories.show', 'luxury').'">Full collection</a>', false);

        // Same manufacturer first, as in the concept.
        $this->assertSame(['porsche-911-gt3-rs', 'porsche-taycan-turbo-gt'], $related->take(2)->pluck('slug')->all());
    }

    public function test_every_vehicle_link_on_the_site_leads_to_a_vehicle_page(): void
    {
        // All 33 cards in the directory, plus the homepage and Porsche page links.
        $html = $this->get(route('vehicles.index'))->getContent()
            .$this->get(route('home'))->getContent()
            .$this->get(route('manufacturers.show', 'porsche'))->getContent();
        preg_match_all('#href="'.preg_quote(url('/vehicles'), '#').'/([a-z0-9-]+)"#', $html, $matches);
        $slugs = array_unique($matches[1]);

        $this->assertCount(33, $slugs);
        foreach ($slugs as $slug) {
            $this->get(route('vehicles.show', $slug))->assertOk(); // the Jesko: its experience page (JeskoPageTest)
        }
    }

    public function test_an_unknown_vehicle_shows_the_concept_not_found_page(): void
    {
        $this->get('/vehicles/no-such-car')
            ->assertNotFound()
            ->assertSee('Vehicle not found')
            ->assertSee('Unknown')
            ->assertSee('machine.')
            ->assertSee('href="'.route('home').'">Return home</a>', false)
            ->assertDontSee('Road')                         // not the general 404 page
            ->assertSee('aria-label="Primary"', false);     // inside the normal layout
    }

    public function test_the_jesko_has_its_own_experience_page_instead_of_the_shared_one(): void
    {
        $this->get(route('vehicles.show', 'koenigsegg-jesko'))
            ->assertOk()
            ->assertSee('Vehicle experience / 13')
            ->assertDontSee('A machine with a')       // not the shared vehicle page
            ->assertDontSee('eight-scene 3D study');  // nor the shared studio
    }

    public function test_the_number_of_queries_does_not_depend_on_the_vehicle(): void
    {
        $countQueries = function (string $slug): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route('vehicles.show', $slug))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        // Four exterior photographs vs. two exterior + one interior.
        $this->assertSame($countQueries('aston-martin-db12'), $countQueries('koenigsegg-regera'));
    }
}
