<?php

namespace Tests\Feature\Admin;

use App\Models\AdminActivity;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Support\TestImages;
use Tests\TestCase;

/**
 * Vehicle photograph management (Stage 7C-3, Admin\VehicleImageController,
 * App\Services\VehicleImageStorage). The "uploads" disk is replaced by a
 * fake one, so no test ever writes to public/uploads.
 */
class VehicleImageManagementTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
    }

    private function admin(): User
    {
        return User::where('email', config('admin.email'))->firstOrFail();
    }

    private function vehicle(string $slug): Vehicle
    {
        return Vehicle::where('slug', $slug)->firstOrFail();
    }

    private function credits(array $overrides = []): array
    {
        return [
            'type' => 'exterior',
            'alt' => 'BMW M5 at a motor show',
            'creator' => 'Test Photographer',
            'source_name' => 'Wikimedia Commons',
            'source_url' => 'https://commons.wikimedia.org/wiki/File:Example.jpg',
            'license' => 'CC BY-SA 4.0',
            ...$overrides,
        ];
    }

    private function upload(string $slug, array $data = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->admin())->post(route('admin.vehicles.images.store', $slug), [
            'photo' => TestImages::jpeg(), ...$this->credits(), ...$data,
        ]);
    }

    /** Paths of a vehicle's photographs of one type, in display order. */
    private function order(string $slug, string $type): array
    {
        return $this->vehicle($slug)->images()->where('type', $type)->pluck('path')->all();
    }

    /** The image paths on the public vehicle page, in page order. */
    private function publicPhotoPaths(string $slug): array
    {
        preg_match_all('#data-image-figure>\s*<img src="'.preg_quote(url('/'), '#').'/([^"]+)"#', $this->get(route('vehicles.show', $slug))->getContent(), $matches);

        return $matches[1];
    }

    // ---- Access ----

    public function test_guests_and_normal_users_cannot_manage_photographs(): void
    {
        $image = $this->vehicle('bmw-m5')->images()->first();

        $this->get(route('admin.vehicles.images.create', 'bmw-m5'))->assertRedirect(route('admin.login'));
        $this->post(route('admin.vehicles.images.store', 'bmw-m5'), ['photo' => TestImages::jpeg(), ...$this->credits()])->assertRedirect(route('admin.login'));

        $visitor = User::factory()->create();
        $this->actingAs($visitor)->post(route('admin.vehicles.images.store', 'bmw-m5'), ['photo' => TestImages::jpeg(), ...$this->credits()])->assertForbidden();
        $this->actingAs($visitor)->delete(route('admin.vehicles.images.destroy', ['bmw-m5', $image]))->assertForbidden();
        $this->actingAs($visitor)->patch(route('admin.vehicles.images.move', ['bmw-m5', $image]), ['direction' => 'down'])->assertForbidden();

        $this->assertModelExists($image);
        $this->assertSame([], Storage::disk('uploads')->allFiles());
    }

    // ---- Uploading ----

    public function test_a_jpeg_is_uploaded_to_the_vehicles_folder_and_added_at_the_end(): void
    {
        $before = $this->order('bmw-m5', 'exterior');

        $this->actingAs($this->admin())->get(route('admin.vehicles.images.create', ['bmw-m5', 'type' => 'interior']))
            ->assertOk()
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('<option value="interior" selected>', false);

        $this->upload('bmw-m5')
            ->assertRedirect(route('admin.vehicles.show', 'bmw-m5').'#photographs')
            ->assertSessionHas('status', 'Exterior photograph added as number '.(count($before) + 1).'.');

        $image = $this->vehicle('bmw-m5')->images()->where('type', 'exterior')->get()->last();
        $this->assertMatchesRegularExpression('#^uploads/vehicles/bmw-m5/[A-Za-z0-9]{40}\.jpg$#', $image->path); // random, safe name
        Storage::disk('uploads')->assertExists(str_replace('uploads/', '', $image->path));
        $this->assertSame([...$before, $image->path], $this->order('bmw-m5', 'exterior'));
        $this->assertSame('Test Photographer', $image->creator);

        // The stored file is byte-for-byte the upload: no resizing or recompression.
        $this->assertSame(
            filesize(public_path('images/vehicles/aston-martin-db12/exterior-01.jpg')),
            Storage::disk('uploads')->size(str_replace('uploads/', '', $image->path)),
        );
    }

    public function test_png_and_webp_are_accepted(): void
    {
        $this->upload('bmw-m5', ['photo' => TestImages::png(1600)])->assertSessionHasNoErrors();
        $this->upload('bmw-m5', ['photo' => TestImages::webp(1200)])->assertSessionHasNoErrors(); // exactly the minimum

        $paths = $this->order('bmw-m5', 'exterior');
        $this->assertStringEndsWith('.png', $paths[count($paths) - 2]);
        $this->assertStringEndsWith('.webp', end($paths));
    }

    public function test_an_upload_appears_on_the_public_page(): void
    {
        $this->upload('bmw-m5', ['type' => 'interior']);
        $path = $this->vehicle('bmw-m5')->interiorImages()->value('path');

        $this->get(route('vehicles.show', 'bmw-m5'))
            ->assertSee('src="'.asset($path).'"', false)
            ->assertDontSee('Exact <!-- -->M5<!-- --> <!-- -->interior<!-- --> required.', false); // the notice is gone
    }

    // ---- Validation ----

    public function test_wrong_formats_are_rejected_by_their_content_not_their_name(): void
    {
        $cases = [
            'text renamed to .jpg' => TestImages::file('just some text', 'photo.jpg', 'image/jpeg'),
            'PHP script named .jpg' => TestImages::file('<?php echo "hi"; ?>', 'photo.jpg', 'image/jpeg'),
            'SVG image' => TestImages::file('<svg xmlns="http://www.w3.org/2000/svg" width="2000" height="900"/>', 'photo.svg', 'image/svg+xml'),
            'GIF image' => TestImages::file("GIF89a\x40\x06\x84\x03".str_repeat("\x00", 20), 'photo.gif', 'image/gif'),
        ];

        foreach ($cases as $label => $file) {
            $this->upload('bmw-m5', ['photo' => $file])
                ->assertSessionHasErrors(['photo' => 'The photograph must be a JPEG, PNG or WebP image.']);
        }

        $this->assertSame([], Storage::disk('uploads')->allFiles(), 'nothing may be stored');
    }

    public function test_files_over_5_mb_are_rejected(): void
    {
        $this->upload('bmw-m5', ['photo' => TestImages::jpeg('big.jpg', 5 * 1024 * 1024)])
            ->assertSessionHasErrors(['photo' => 'The photograph may not be larger than 5 MB.']);
        $this->assertSame([], Storage::disk('uploads')->allFiles());
    }

    public function test_images_narrower_than_1200_pixels_are_rejected(): void
    {
        $this->upload('bmw-m5', ['photo' => TestImages::png(1199)])
            ->assertSessionHasErrors(['photo' => 'The photograph must be at least 1200 pixels wide.']);
        $this->upload('bmw-m5', ['photo' => TestImages::webp(800)])->assertSessionHasErrors('photo');
        $this->assertSame([], Storage::disk('uploads')->allFiles());
    }

    public function test_a_file_and_complete_credits_are_required(): void
    {
        $count = VehicleImage::count();

        $this->actingAs($this->admin())->post(route('admin.vehicles.images.store', 'bmw-m5'), ['type' => 'sideways', 'source_url' => 'not-a-url'])
            ->assertSessionHasErrors(['photo' => 'Choose a photograph to upload.', 'type', 'alt', 'creator', 'source_name', 'source_url', 'license']);

        $this->assertSame($count, VehicleImage::count());
    }

    // ---- Scoping ----

    public function test_a_photograph_cannot_be_reached_through_another_vehicle(): void
    {
        $db12Photo = $this->vehicle('aston-martin-db12')->images()->first();

        $this->actingAs($this->admin())->get(route('admin.vehicles.images.edit', ['bmw-m5', $db12Photo]))->assertNotFound();
        $this->actingAs($this->admin())->put(route('admin.vehicles.images.update', ['bmw-m5', $db12Photo]), $this->credits(['alt' => 'Hijacked']))->assertNotFound();
        $this->actingAs($this->admin())->delete(route('admin.vehicles.images.destroy', ['bmw-m5', $db12Photo]))->assertNotFound();
        $this->actingAs($this->admin())->patch(route('admin.vehicles.images.move', ['bmw-m5', $db12Photo]), ['direction' => 'down'])->assertNotFound();

        $this->assertSame($db12Photo->alt, $db12Photo->fresh()->alt);
        $this->assertSame(1, $db12Photo->fresh()->sort_order);
    }

    public function test_the_type_cannot_be_changed_when_editing(): void
    {
        $image = $this->vehicle('bmw-m5')->exteriorImages()->first();

        $this->actingAs($this->admin())->put(route('admin.vehicles.images.update', ['bmw-m5', $image]), $this->credits(['type' => 'interior', 'vehicle_id' => 1]))
            ->assertSessionHasNoErrors();

        $image->refresh();
        $this->assertSame('exterior', $image->type);
        $this->assertSame($this->vehicle('bmw-m5')->id, $image->vehicle_id);
    }

    // ---- Editing and replacing ----

    public function test_credits_can_be_edited_without_a_new_file(): void
    {
        $image = $this->vehicle('bmw-m5')->exteriorImages()->first();
        $path = $image->path;

        $this->actingAs($this->admin())->get(route('admin.vehicles.images.edit', ['bmw-m5', $image]))
            ->assertOk()
            ->assertSee('A project file (committed with the website).');

        $this->actingAs($this->admin())->put(route('admin.vehicles.images.update', ['bmw-m5', $image]), $this->credits(['alt' => 'An edited description']))
            ->assertSessionHas('status', 'Photograph details saved.');

        $this->assertSame('An edited description', $image->fresh()->alt);
        $this->assertSame($path, $image->fresh()->path);
    }

    public function test_replacing_an_uploaded_photograph_deletes_the_old_file_after_saving_the_new_one(): void
    {
        $this->upload('bmw-m5');
        $image = $this->vehicle('bmw-m5')->exteriorImages()->get()->last();
        $oldFile = str_replace('uploads/', '', $image->path);

        $this->actingAs($this->admin())->put(route('admin.vehicles.images.update', ['bmw-m5', $image]), ['photo' => TestImages::png(1600), ...$this->credits()])
            ->assertSessionHas('status', 'Photograph replaced.');

        $image->refresh();
        $this->assertStringEndsWith('.png', $image->path);
        Storage::disk('uploads')->assertExists(str_replace('uploads/', '', $image->path));
        Storage::disk('uploads')->assertMissing($oldFile);
        $this->assertCount(1, Storage::disk('uploads')->allFiles());
    }

    public function test_replacing_a_project_photograph_keeps_the_committed_file(): void
    {
        $image = $this->vehicle('bmw-m5')->exteriorImages()->first();
        $committed = public_path($image->path);
        $hash = hash_file('sha256', $committed);

        $this->actingAs($this->admin())->put(route('admin.vehicles.images.update', ['bmw-m5', $image]), ['photo' => TestImages::png(1600), ...$this->credits()])
            ->assertSessionHas('status', 'Photograph replaced.');

        $this->assertStringStartsWith('uploads/vehicles/bmw-m5/', $image->fresh()->path);
        $this->assertFileExists($committed);
        $this->assertSame($hash, hash_file('sha256', $committed)); // unchanged
    }

    public function test_an_invalid_replacement_changes_nothing(): void
    {
        $image = $this->vehicle('bmw-m5')->exteriorImages()->first();

        $this->actingAs($this->admin())->put(route('admin.vehicles.images.update', ['bmw-m5', $image]), ['photo' => TestImages::png(900), ...$this->credits(['alt' => 'Changed'])])
            ->assertSessionHasErrors('photo');

        $this->assertSame($image->path, $image->fresh()->path);
        $this->assertNotSame('Changed', $image->fresh()->alt);
        $this->assertSame([], Storage::disk('uploads')->allFiles());
    }

    // ---- Database failures ----

    public function test_a_failed_database_insert_leaves_no_orphaned_file(): void
    {
        VehicleImage::creating(fn () => throw new RuntimeException('Simulated database failure'));
        $count = VehicleImage::count();

        $this->upload('bmw-m5')->assertServerError();

        $this->assertSame($count, VehicleImage::count());
        $this->assertSame([], Storage::disk('uploads')->allFiles(), 'the new file must be removed again');
    }

    public function test_a_failed_replacement_keeps_the_previous_file_and_row(): void
    {
        $this->upload('bmw-m5');
        $image = $this->vehicle('bmw-m5')->exteriorImages()->get()->last();
        $oldFile = str_replace('uploads/', '', $image->path);

        VehicleImage::updating(fn () => throw new RuntimeException('Simulated database failure'));
        $this->actingAs($this->admin())->put(route('admin.vehicles.images.update', ['bmw-m5', $image]), ['photo' => TestImages::png(1600), ...$this->credits()])
            ->assertServerError();

        $this->assertSame($image->path, $image->fresh()->path); // the row still points at the old file
        Storage::disk('uploads')->assertExists($oldFile);       // which still exists
        $this->assertSame([$oldFile], Storage::disk('uploads')->allFiles()); // and the new file was removed
    }

    // ---- Deleting ----

    public function test_deleting_an_uploaded_photograph_removes_its_file_and_closes_the_gap(): void
    {
        $this->upload('bmw-m5');
        $this->upload('bmw-m5', ['photo' => TestImages::png(1600)]);
        $uploaded = $this->vehicle('bmw-m5')->exteriorImages()->get();
        $first = $uploaded[count($uploaded) - 2];

        $this->actingAs($this->admin())->delete(route('admin.vehicles.images.destroy', ['bmw-m5', $first]))
            ->assertSessionHas('status', 'Photograph removed.');

        $this->assertModelMissing($first);
        Storage::disk('uploads')->assertMissing(str_replace('uploads/', '', $first->path));
        $this->assertSame(range(1, count($uploaded) - 1), $this->vehicle('bmw-m5')->exteriorImages()->pluck('sort_order')->all());
    }

    public function test_deleting_a_project_photograph_never_deletes_the_committed_file(): void
    {
        $image = $this->vehicle('bmw-m5')->exteriorImages()->first();
        $committed = public_path($image->path);

        $this->actingAs($this->admin())->delete(route('admin.vehicles.images.destroy', ['bmw-m5', $image]));

        $this->assertModelMissing($image);
        $this->assertFileExists($committed);
    }

    public function test_deleting_a_vehicle_removes_its_uploaded_files_but_not_project_files(): void
    {
        $this->upload('bmw-m5');
        $committed = public_path($this->vehicle('bmw-m5')->exteriorImages()->value('path'));
        $this->assertCount(1, Storage::disk('uploads')->allFiles());

        $this->actingAs($this->admin())->delete(route('admin.vehicles.destroy', 'bmw-m5'));

        $this->assertSame([], Storage::disk('uploads')->allFiles());
        $this->assertFileExists($committed);
    }

    // ---- Ordering ----

    public function test_moving_a_photograph_changes_only_its_own_type_and_the_public_order(): void
    {
        // The Bentayga has 4 exterior and 3 interior photographs.
        $exterior = $this->order('bentley-bentayga', 'exterior');
        $interior = $this->order('bentley-bentayga', 'interior');
        $second = $this->vehicle('bentley-bentayga')->exteriorImages()->get()[1];

        $this->actingAs($this->admin())->patch(route('admin.vehicles.images.move', ['bentley-bentayga', $second]), ['direction' => 'up'])
            ->assertSessionHas('status', 'Order changed.');

        // The 2nd exterior photograph is now the hero; the interior order is untouched.
        $this->assertSame([$exterior[1], $exterior[0], $exterior[2], $exterior[3]], $this->order('bentley-bentayga', 'exterior'));
        $this->assertSame($interior, $this->order('bentley-bentayga', 'interior'));
        $this->assertSame([1, 2, 3, 4], $this->vehicle('bentley-bentayga')->exteriorImages()->pluck('sort_order')->all());
        $this->assertSame([1, 2, 3], $this->vehicle('bentley-bentayga')->interiorImages()->pluck('sort_order')->all());

        // The public page uses the new order. Page order: hero, two design
        // photographs, 04 interior, 05 exterior gallery, 06 interior gallery.
        $this->assertSame(
            [$exterior[1], $exterior[0], $exterior[2], $interior[0], $exterior[3], $interior[1], $interior[2]],
            $this->publicPhotoPaths('bentley-bentayga'),
        );
    }

    public function test_moving_down_and_at_the_ends(): void
    {
        $images = $this->vehicle('bentley-bentayga')->interiorImages()->get();
        $paths = $images->pluck('path')->all();

        $this->actingAs($this->admin())->patch(route('admin.vehicles.images.move', ['bentley-bentayga', $images[0]]), ['direction' => 'down']);
        $this->assertSame([$paths[1], $paths[0], $paths[2]], $this->order('bentley-bentayga', 'interior'));

        // The last one cannot move further down; nothing changes.
        $this->actingAs($this->admin())->patch(route('admin.vehicles.images.move', ['bentley-bentayga', $images[2]]), ['direction' => 'down'])
            ->assertSessionHas('status', 'That photograph is already last.');
        $this->assertSame([$paths[1], $paths[0], $paths[2]], $this->order('bentley-bentayga', 'interior'));
    }

    public function test_invalid_move_requests_are_rejected(): void
    {
        $image = $this->vehicle('bentley-bentayga')->exteriorImages()->first();
        $order = $this->order('bentley-bentayga', 'exterior');

        foreach ([[], ['direction' => 'sideways'], ['direction' => ['up']]] as $data) {
            $this->actingAs($this->admin())->patch(route('admin.vehicles.images.move', ['bentley-bentayga', $image]), $data)
                ->assertSessionHasErrors('direction');
        }
        $this->actingAs($this->admin())->get('/admin/vehicles/bentley-bentayga/images/'.$image->id.'/move')->assertStatus(405);

        $this->assertSame($order, $this->order('bentley-bentayga', 'exterior'));
    }

    // ---- Activity and the details page ----

    public function test_photograph_changes_are_recorded(): void
    {
        $this->upload('bmw-m5');
        $image = $this->vehicle('bmw-m5')->exteriorImages()->get()->last();
        $this->actingAs($this->admin())->patch(route('admin.vehicles.images.move', ['bmw-m5', $image]), ['direction' => 'up']);
        $this->actingAs($this->admin())->delete(route('admin.vehicles.images.destroy', ['bmw-m5', $image]));

        $this->assertSame(
            ['added a photograph to', 'reordered the photographs of', 'removed a photograph from'],
            AdminActivity::orderBy('id')->pluck('action')->all(),
        );
        $this->assertSame(['BMW M5'], AdminActivity::distinct()->pluck('subject_label')->all());
    }

    public function test_the_details_page_offers_the_photograph_controls(): void
    {
        $vehicle = $this->vehicle('bentley-bentayga');
        $first = $vehicle->exteriorImages()->first();
        $last = $vehicle->exteriorImages()->get()->last();

        $html = $this->actingAs($this->admin())->get(route('admin.vehicles.show', $vehicle))
            ->assertOk()
            ->assertSee('href="'.route('admin.vehicles.images.create', [$vehicle, 'type' => 'exterior']).'"', false)
            ->assertSee('href="'.route('admin.vehicles.images.create', [$vehicle, 'type' => 'interior']).'"', false)
            ->assertSee('href="'.route('admin.vehicles.images.edit', [$vehicle, $first]).'"', false)
            ->assertSee('Project file')
            ->getContent();

        // The first photograph has no "Move up", the last no "Move down":
        // each has exactly one move form.
        $this->assertSame(1, preg_match_all('#'.preg_quote(route('admin.vehicles.images.move', [$vehicle, $first]), '#').'"#', $html)); // only "down"
        $this->assertSame(1, preg_match_all('#'.preg_quote(route('admin.vehicles.images.move', [$vehicle, $last]), '#').'"#', $html));  // only "up"
    }
}
