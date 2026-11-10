<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\ManufacturerMilestone;
use App\Models\Vehicle;
use App\Models\VehicleImage;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Checks that the seeded database faithfully reproduces the concept's
 * content, and that the table constraints protect it.
 */
class SeededContentTest extends TestCase
{
    use RefreshDatabase;

    /** Run DatabaseSeeder before each test (tests use an in-memory SQLite database). */
    protected bool $seed = true;

    public function test_collection_totals_match_the_concept(): void
    {
        $this->assertSame(3, Category::count());
        $this->assertSame(11, Manufacturer::count());
        $this->assertSame(33, Vehicle::count());
        $this->assertSame(139, VehicleImage::count());
        $this->assertSame(6, ManufacturerMilestone::count());
    }

    public function test_vehicles_are_split_across_the_three_categories(): void
    {
        $counts = Category::withCount('vehicles')->pluck('vehicles_count', 'slug')->all();

        $this->assertSame(['luxury' => 15, 'sports' => 12, 'pickup-trucks' => 6], $counts);
    }

    public function test_every_vehicle_matches_its_concept_record(): void
    {
        $records = require database_path('seeders/data/vehicles.php');

        foreach ($records as $record) {
            $vehicle = Vehicle::with('manufacturer', 'category')->where('slug', $record['slug'])->firstOrFail();

            $this->assertSame($record['manufacturer'], $vehicle->manufacturer->name, $record['slug']);
            $this->assertSame($record['category'], $vehicle->category->slug, $record['slug']);
            $this->assertSame($record['model'], $vehicle->model, $record['slug']);
            $this->assertSame($record['power'], $vehicle->power, $record['slug']);
            $this->assertSame($record['acceleration'], $vehicle->acceleration, $record['slug']);
            $this->assertSame($record['top_speed'], $vehicle->top_speed, $record['slug']);
            $this->assertSame($record['descriptor'], $vehicle->descriptor, $record['slug']);
            $this->assertSame(count($record['images']), $vehicle->images()->count(), $record['slug']);
        }
    }

    public function test_numeric_power_matches_the_displayed_power(): void
    {
        foreach (Vehicle::all() as $vehicle) {
            $digitsOnly = (int) preg_replace('/\D/', '', $vehicle->power);
            $this->assertSame($digitsOnly, $vehicle->power_hp, $vehicle->slug);
        }
    }

    public function test_only_the_jesko_has_a_3d_experience(): void
    {
        $this->assertSame(
            ['koenigsegg-jesko'],
            Vehicle::where('has_3d_experience', true)->pluck('slug')->all(),
        );
    }

    public function test_only_porsche_has_a_manufacturer_page_with_its_six_milestones(): void
    {
        $this->assertSame(['porsche'], Manufacturer::where('has_page', true)->pluck('slug')->all());

        $porsche = Manufacturer::where('slug', 'porsche')->firstOrFail();
        $this->assertSame(1931, $porsche->founded_year);
        $this->assertSame('Ferdinand Porsche', $porsche->founder);
        $this->assertSame('Stuttgart, Germany', $porsche->home_city);
        $this->assertSame([1931, 1948, 1963, 1970, 2002, 2019], $porsche->milestones->pluck('year')->all());
    }

    public function test_every_image_record_points_to_a_real_local_file(): void
    {
        foreach (VehicleImage::all() as $image) {
            $this->assertFileExists(public_path($image->path));
            $this->assertStringStartsWith('images/vehicles/', $image->path);
        }

        foreach (Category::all() as $category) {
            $this->assertFileExists(public_path($category->hero_image_path));
        }

        foreach (config('site_media.credits') as $credit) {
            $this->assertFileExists(public_path($credit['path']));
        }
    }

    public function test_image_credits_name_the_real_source(): void
    {
        // The concept captioned every image "Wikimedia Commons"; Unsplash ones are now credited correctly.
        $this->assertSame(7, VehicleImage::where('source_name', 'Unsplash')->count());
        $this->assertSame(0, VehicleImage::where('source_name', 'Unsplash')->where('source_url', 'like', '%wikimedia%')->count());
        $this->assertSame(0, VehicleImage::where('source_name', 'Wikimedia Commons')->where('source_url', 'not like', '%wikimedia%')->count());
    }

    public function test_relationships_connect_the_tables(): void
    {
        $jesko = Vehicle::where('slug', 'koenigsegg-jesko')->firstOrFail();

        $this->assertSame('Koenigsegg', $jesko->manufacturer->name);
        $this->assertSame('luxury', $jesko->category->slug);
        $this->assertSame('Koenigsegg Jesko', $jesko->fullName());
        $this->assertCount(4, $jesko->exteriorImages);
        $this->assertCount(0, $jesko->interiorImages);
        $this->assertTrue($jesko->images->first()->vehicle->is($jesko));
        $this->assertSame(3, Manufacturer::where('slug', 'koenigsegg')->firstOrFail()->vehicles()->count());
    }

    public function test_running_the_seeder_again_does_not_duplicate_anything(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(33, Vehicle::count());
        $this->assertSame(139, VehicleImage::count());
        $this->assertSame(6, ManufacturerMilestone::count());
    }

    public function test_deleting_a_vehicle_also_deletes_its_images(): void
    {
        $vehicle = Vehicle::where('slug', 'bentley-bentayga')->firstOrFail();
        $imageCount = $vehicle->images()->count();

        $vehicle->delete();

        $this->assertSame(139 - $imageCount, VehicleImage::count());
    }

    public function test_a_manufacturer_with_vehicles_cannot_be_deleted(): void
    {
        $this->expectException(QueryException::class);

        Manufacturer::where('slug', 'porsche')->firstOrFail()->delete();
    }

    public function test_the_database_rejects_an_unknown_image_type(): void
    {
        $this->expectException(QueryException::class);

        DB::table('vehicle_images')->insert([
            'vehicle_id' => Vehicle::first()->id,
            'type' => 'engine-bay',
            'path' => 'x.jpg', 'alt' => 'x', 'creator' => 'x',
            'source_name' => 'x', 'source_url' => 'x', 'license' => 'x', 'sort_order' => 1,
        ]);
    }
}
