<?php

namespace Tests\Feature\Admin;

use App\Jobs\OptimizeVehicleModel;
use App\Models\ModelOptimization;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleModel;
use App\Services\Models\ModelLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\ModelTestHelpers;
use Tests\TestCase;

/**
 * 3D model management (Stage 7D): Admin\VehicleModelController and
 * App\Services\Models\ModelLibrary.
 *
 * The Node.js tools are faked here (ModelTestHelpers::fakeModelTools), so
 * these tests check the PHP rules: access, registration, uploads, the size
 * threshold, optimisation runs, approval, publishing, rollback and deletion.
 * Files are written only to a fake "uploads" disk and a temporary public
 * folder; the project's real files are never touched.
 */
class ModelManagementTest extends TestCase
{
    use ModelTestHelpers;
    use RefreshDatabase;

    protected bool $seed = true;

    private const DB12 = 'aston-martin-db12';
    private const JESKO = 'koenigsegg-jesko';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
        $this->fakeModelTools();
    }

    private function admin(): User
    {
        return User::where('email', config('admin.email'))->firstOrFail();
    }

    private function vehicle(string $slug = self::DB12): Vehicle
    {
        return Vehicle::where('slug', $slug)->firstOrFail();
    }

    private function asAdmin(): static
    {
        return $this->actingAs($this->admin());
    }

    /** Uploads a GLB (default: the small cube) through the form. */
    private function upload(string $slug = self::DB12, ?string $bytes = null, string $name = 'model.glb'): TestResponse
    {
        $file = UploadedFile::fake()->createWithContent($name, $bytes ?? $this->glb());

        return $this->asAdmin()->post(route('admin.models.upload', $slug), ['model_file' => $file]);
    }

    /** A model row created directly (for the decision tests): a 2,048-byte cube. */
    private function makeModel(string $slug = self::DB12, array $attributes = []): VehicleModel
    {
        $path = 'uploads/models/'.$slug.'/originals/'.uniqid().'.glb';
        $bytes = $this->glb(2048);
        Storage::disk('uploads')->put(substr($path, strlen('uploads/')), $bytes);

        return $this->vehicle($slug)->models()->create([
            'kind' => VehicleModel::KIND_ORIGINAL,
            'source' => VehicleModel::SOURCE_UPLOADED,
            'path' => $path,
            'original_filename' => 'model.glb',
            'size_bytes' => strlen($bytes),
            'sha256' => hash('sha256', $bytes),
            'status' => VehicleModel::STATUS_AWAITING_APPROVAL,
            'validated_at' => now(),
            'triangle_count' => 12,
            ...$attributes,
        ]);
    }

    private function approve(VehicleModel $model): TestResponse
    {
        return $this->asAdmin()->post(route('admin.models.approve', [$model->vehicle, $model]), ['previewed' => '1']);
    }

    private function publish(VehicleModel $model): TestResponse
    {
        return $this->asAdmin()->post(route('admin.models.publish', [$model->vehicle, $model]));
    }

    private function settings(string $slug = self::DB12)
    {
        return $this->vehicle($slug)->threeDSettings()->first();
    }

    // ------------------------------------------------------------ access

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get(route('admin.models.index'))->assertRedirect(route('login'));
        $this->get(route('admin.models.show', self::DB12))->assertRedirect(route('login'));
        $this->post(route('admin.models.upload', self::DB12))->assertRedirect(route('login'));
        $this->assertSame(0, VehicleModel::count());
    }

    public function test_signed_in_users_who_are_not_administrators_are_refused(): void
    {
        $user = User::factory()->create(['is_admin' => false]);
        $model = $this->makeModel(attributes: ['status' => VehicleModel::STATUS_APPROVED]);

        $this->actingAs($user)->get(route('admin.models.index'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.models.status', self::DB12))->assertForbidden();
        $this->actingAs($user)->post(route('admin.models.publish', [self::DB12, $model]))->assertForbidden();
        $this->assertNull($this->settings()->published_model_id);
    }

    // ---------------------------------------------------------- the pages

    public function test_the_overview_lists_every_vehicle_with_its_3d_state(): void
    {
        $response = $this->asAdmin()->get(route('admin.models.index'))->assertOk();

        foreach (Vehicle::all() as $vehicle) {
            $response->assertSee(route('admin.models.show', $vehicle), false);
        }
        // Nothing added yet: 33 × "Not added"; the Jesko is NOT shown as missing.
        $this->assertSame(33, substr_count($response->getContent(), '>Not added<')); // one badge per row
        $response->assertSee('Not added · 33')
            ->assertSee('Website uses its existing public file')
            ->assertDontSee('Website model file missing')
            ->assertSee('Add a model.')
            ->assertSee('60.0 MB');
    }

    public function test_the_overview_shows_plain_statuses_and_next_steps(): void
    {
        // Failed: the last optimisation of the newest original failed.
        $original = $this->makeModel(attributes: ['size_bytes' => 80 * 1048576, 'validator_warnings' => 3, 'status' => VehicleModel::STATUS_REJECTED]);
        $original->optimizations()->create([
            'trigger' => 'automatic', 'profile' => 'balanced', 'texture_size' => 2048, 'geometry_percent' => 75,
            'compression' => 'meshopt', 'status' => ModelOptimization::STATUS_FAILED, 'error' => 'boom', 'size_before' => 80 * 1048576,
        ]);
        $this->makeModel('bmw-m5');                                                     // Needs review (preview + approve)
        $this->makeModel('porsche-911-gt3-rs', ['status' => VehicleModel::STATUS_APPROVED]); // Needs review (publish)
        $live = $this->makeModel('porsche-911-carrera', ['status' => VehicleModel::STATUS_APPROVED]);
        $this->publish($live);                                                          // Published
        $this->makeRun($this->makeModel('ford-mustang-gt', ['status' => VehicleModel::STATUS_INVALID]), ModelOptimization::STATUS_QUEUED); // Processing wins
        $this->makeModel('bentley-bentayga', ['status' => VehicleModel::STATUS_INVALID]); // Failed validation

        $this->asAdmin()->get(route('admin.models.index'))->assertOk()
            ->assertSee('Published · 1')
            ->assertSee('Needs review · 2')
            ->assertSee('Processing · 1')
            ->assertSee('Failed · 2')
            ->assertSee('Not added · 27')
            ->assertSee('The last optimisation failed. Open the model to retry.')
            ->assertSee('The model failed validation. Add a corrected file.')
            ->assertSee('Preview the model, then approve it.')
            ->assertSee('Publish the approved model.')
            ->assertSee('Nothing to do. Add a new model to replace it.')
            ->assertSee('Wait for the optimisation to start, or cancel it.')
            ->assertDontSee('3 validator warning(s)'); // technical details stay on the vehicle page
    }

    public function test_the_model_page_of_a_standard_vehicle(): void
    {
        $this->asAdmin()->get(route('admin.models.show', self::DB12))->assertOk()
            ->assertSee('Aston Martin')
            ->assertSee('Shows “3D model reserved” (no model yet).', false)
            ->assertSee('Not added')
            ->assertSee('aria-current="step"', false)
            ->assertSee('Register existing model')
            ->assertSee('Upload a model')
            ->assertSee('Advanced settings')
            ->assertSee('Save framing')
            ->assertDontSee('Your models')
            ->assertSee('No optimisations yet.')
            ->assertSee('data-model-viewer', false)
            ->assertSee('data-status-url="'.route('admin.models.status', self::DB12).'"', false);
    }

    public function test_add_a_model_is_open_until_there_is_one_and_advanced_settings_stay_folded(): void
    {
        $folds = function () {
            preg_match_all('#<details class="admin-advanced[^"]*" id="([a-z-]+)"\s*(open)?\s*>#', $this->asAdmin()->get(route('admin.models.show', self::DB12))->getContent(), $m, PREG_SET_ORDER);

            return collect($m)->mapWithKeys(fn ($match) => [$match[1] => ($match[2] ?? '') === 'open'])->all();
        };

        $this->assertSame(['add-model' => true, 'advanced' => false], $folds());
        $this->makeModel();
        $this->assertSame(['add-model' => false, 'advanced' => false], $folds());

        // A framing error opens Advanced settings, so the message is visible.
        $this->asAdmin()->from(route('admin.models.show', self::DB12))->put(route('admin.models.framing', self::DB12), ['preset' => 'coupe', 'scale' => '0']);
        $this->assertSame(['add-model' => false, 'advanced' => true], $folds());
    }

    public function test_the_jesko_page_keeps_its_own_camera_path_and_names_the_fallback(): void
    {
        $this->asAdmin()->get(route('admin.models.show', self::JESKO))->assertOk()
            ->assertSee('public/models/jesko/koenigsegg-jesko-attack.glb')
            ->assertSee('resources/js/three/jesko-experience.js')
            ->assertDontSee('Save framing');
    }

    public function test_the_sidebar_and_the_vehicle_page_link_to_the_model_pages(): void
    {
        $this->asAdmin()->get(route('admin.dashboard'))->assertSee('href="'.route('admin.models.index').'"', false);
        $this->asAdmin()->get(route('admin.vehicles.show', self::DB12))
            ->assertSee('href="'.route('admin.models.show', self::DB12).'"', false)
            ->assertDontSee('managed in a later stage');
    }

    // ------------------------------------------------------- registration

    public function test_registering_an_existing_file_validates_it_and_never_changes_it(): void
    {
        $this->useTemporaryPublic();
        $path = $this->putPublicModel('models/vehicles/db12.glb', $bytes = $this->glb());

        $this->asAdmin()->post(route('admin.models.register', self::DB12), ['path' => $path])
            ->assertRedirect(route('admin.models.show', self::DB12))
            ->assertSessionHas('status', fn ($message) => str_contains($message, 'within the size threshold'));

        $model = VehicleModel::sole();
        $this->assertSame($path, $model->path);
        $this->assertSame(VehicleModel::SOURCE_REGISTERED, $model->source);
        $this->assertSame(VehicleModel::STATUS_AWAITING_APPROVAL, $model->status);
        $this->assertSame(strlen($bytes), $model->size_bytes);
        $this->assertSame(hash('sha256', $bytes), $model->sha256);
        $this->assertNotNull($model->validated_at);
        $this->assertSame(12, $model->triangle_count);
        $this->assertSame(0, ModelOptimization::count());
        $this->assertSame($bytes, file_get_contents(public_path($path)));      // untouched
        $this->assertSame([], Storage::disk('uploads')->allFiles());           // no copy made
        $this->assertDatabaseHas('admin_activities', ['action' => 'registered a 3D model for']);

        // The page shows the size and the threshold outcome.
        $this->asAdmin()->get(route('admin.models.show', self::DB12))
            ->assertSee('Passed the size threshold (60.0 MB)')
            ->assertSee('Approve');
    }

    public function test_only_listed_files_can_be_registered(): void
    {
        $root = $this->useTemporaryPublic();
        $this->putPublicModel('models/vehicles/db12.glb', $this->glb());
        file_put_contents($root.'/secret.glb', $this->glb()); // outside public/models

        foreach (['../.env', 'secret.glb', 'models/../secret.glb', 'models/vehicles/missing.glb', 'models/vehicles/db12.txt', ''] as $path) {
            $this->asAdmin()->post(route('admin.models.register', self::DB12), ['path' => $path])->assertSessionHasErrors('path');
        }
        $this->assertSame(0, VehicleModel::count());
    }

    public function test_a_file_can_be_registered_only_once(): void
    {
        $this->useTemporaryPublic();
        $path = $this->putPublicModel('models/vehicles/db12.glb', $this->glb());

        $this->asAdmin()->post(route('admin.models.register', self::DB12), ['path' => $path])->assertSessionHasNoErrors();
        $this->asAdmin()->post(route('admin.models.register', 'bmw-m5'), ['path' => $path])->assertSessionHasErrors(['path' => 'This file is already registered.']);

        $this->assertSame(1, VehicleModel::count());
        // …and it is no longer offered.
        $this->asAdmin()->get(route('admin.models.show', 'bmw-m5'))->assertSee('No unregistered .glb files in public/models');
    }

    // ----------------------------------------------------- the size rule

    public function test_a_model_at_or_below_the_threshold_is_not_optimised_automatically(): void
    {
        Queue::fake();
        $this->setThresholdBytes(4096);

        $this->upload(bytes: $this->glb(4096))->assertSessionHasNoErrors(); // exactly the threshold

        $this->assertSame(4096, VehicleModel::sole()->size_bytes);
        $this->assertSame(0, ModelOptimization::count());
        Queue::assertNothingPushed();
    }

    public function test_a_model_above_the_threshold_is_optimised_automatically_with_balanced(): void
    {
        Queue::fake();
        $this->setThresholdBytes(4096);

        $this->upload(bytes: $this->glb(4100))  // 4 bytes over
            ->assertSessionHas('status', fn ($message) => str_contains($message, 'automatic optimisation (Balanced) has been queued'));

        $run = ModelOptimization::sole();
        $this->assertSame('automatic', $run->trigger);
        $this->assertSame('balanced', $run->profile);
        $this->assertSame([2048, 75, 'meshopt'], [$run->texture_size, $run->geometry_percent, $run->compression]);
        $this->assertSame(ModelOptimization::STATUS_QUEUED, $run->status);
        $this->assertNull($run->user_id);
        $this->assertSame(4100, $run->size_before);
        Queue::assertPushed(OptimizeVehicleModel::class, fn ($job) => $job->optimizationId === $run->id);

        // The original itself still waits for its own decision.
        $this->assertSame(VehicleModel::STATUS_AWAITING_APPROVAL, VehicleModel::sole()->status);
        $this->asAdmin()->get(route('admin.models.show', self::DB12))
            ->assertSee('Larger than the 4 KB threshold, so an optimised copy was made automatically')
            ->assertSee('Waiting to start')
            ->assertSee('data-pending', false);
    }

    public function test_the_threshold_is_an_application_setting_in_megabytes(): void
    {
        Queue::fake();
        $library = app(ModelLibrary::class);
        $this->assertSame(60 * 1048576, $library->thresholdBytes()); // the default, 62,914,560 bytes

        config(['vehicle_3d.models.optimization_threshold_mb' => 0.5]);
        $this->assertSame(524288, $library->thresholdBytes());
    }

    public function test_registration_follows_the_same_size_rule(): void
    {
        Queue::fake();
        $this->useTemporaryPublic();
        $this->setThresholdBytes(4096);
        $small = $this->putPublicModel('models/vehicles/small.glb', $this->glb(4096));
        $large = $this->putPublicModel('models/vehicles/large.glb', $this->glb(8192));

        $this->asAdmin()->post(route('admin.models.register', self::DB12), ['path' => $small]);
        $this->asAdmin()->post(route('admin.models.register', 'bmw-m5'), ['path' => $large]);

        $this->assertSame(['models/vehicles/large.glb'], ModelOptimization::with('sourceModel')->get()->pluck('sourceModel.path')->all());
    }

    public function test_a_dedicated_experience_is_never_optimised_automatically(): void
    {
        Queue::fake();
        $this->useTemporaryPublic();
        $this->setThresholdBytes(4096);
        $path = $this->putPublicModel('models/jesko/test-jesko.glb', $this->glb(8192));

        $this->asAdmin()->post(route('admin.models.register', self::JESKO), ['path' => $path])
            ->assertSessionHas('status', fn ($message) => str_contains($message, 'never optimised automatically'));

        $this->assertSame(0, ModelOptimization::count());
        Queue::assertNothingPushed();
        $this->asAdmin()->get(route('admin.models.show', self::JESKO))
            ->assertSee('this vehicle has a dedicated experience')
            ->assertSee('Queue optimisation'); // manual optimisation stays available
    }

    public function test_registering_the_real_jesko_file_does_not_optimise_or_change_it(): void
    {
        Queue::fake();
        $path = 'models/jesko/koenigsegg-jesko-attack.glb';
        $before = hash_file('sha256', public_path($path));
        $this->fakeModelTools($this->inspectReport(['materials' => 111, 'triangles' => 515378]));

        $this->asAdmin()->post(route('admin.models.register', self::JESKO), ['path' => $path])->assertSessionHasNoErrors();

        $model = VehicleModel::sole();
        $this->assertSame(63264068, $model->size_bytes);       // above 60 MB…
        $this->assertSame(0, ModelOptimization::count());      // …but not optimised
        $this->assertSame($before, $model->sha256);
        $this->assertSame($before, hash_file('sha256', public_path($path)));
        $this->assertSame('290bca8a08a540649325a9f1917272b1906fa65aaec325213c1421841ac95b7a', $before);
    }

    // ------------------------------------------------------------ uploads

    public function test_an_upload_is_stored_under_a_random_name_and_validated(): void
    {
        $this->upload(name: 'My DB12 Model.glb')->assertSessionHasNoErrors();

        $model = VehicleModel::sole();
        $this->assertMatchesRegularExpression('#^uploads/models/aston-martin-db12/originals/[A-Za-z0-9]{40}\.glb$#', $model->path);
        $this->assertSame('My DB12 Model.glb', $model->original_filename);
        $this->assertSame(VehicleModel::SOURCE_UPLOADED, $model->source);
        Storage::disk('uploads')->assertExists(substr($model->path, strlen('uploads/')));
        $this->assertDatabaseHas('admin_activities', ['action' => 'uploaded a 3D model for']);
    }

    public function test_uploads_that_are_not_valid_glb_files_are_refused_before_storing(): void
    {
        $cube = $this->glb();
        $cases = [
            'not a GLB' => ['model.glb', 'just some text pretending to be a model'],
            'wrong extension' => ['model.gltf', $cube],
            'truncated' => ['model.glb', substr($cube, 0, -8)],
            'glTF version 1' => ['model.glb', 'glTF'.pack('V', 1).substr($cube, 8)],
            'external file' => ['model.glb', str_replace('"buffers":[{"byteLength":168}]', '"buffers":[{"uri":"a.bin"}]  ', $cube)],
        ];

        foreach ($cases as $case => [$name, $bytes]) {
            $this->upload(bytes: $bytes, name: $name)->assertSessionHasErrors('model_file', $case);
        }
        $this->upload(bytes: '', name: 'empty.glb')->assertSessionHasErrors('model_file');
        $this->asAdmin()->post(route('admin.models.upload', self::DB12), [])->assertSessionHasErrors(['model_file' => 'Choose a .glb file to upload.']);

        $this->assertSame(0, VehicleModel::count());
        $this->assertSame([], Storage::disk('uploads')->allFiles());
        $this->assertSame([], $this->toolCalls); // refused before the full check
    }

    public function test_uploads_larger_than_the_limit_are_refused(): void
    {
        config(['vehicle_3d.models.upload_max_mb' => 1]);
        $file = UploadedFile::fake()->create('big.glb', 1025); // KB

        $this->asAdmin()->post(route('admin.models.upload', self::DB12), ['model_file' => $file])
            ->assertSessionHasErrors(['model_file' => 'The file is larger than the upload limit of 1 MB. Copy it into public/models and use "Register existing model" instead.']);
        $this->assertSame(0, VehicleModel::count());
    }

    public function test_a_model_that_fails_full_validation_is_kept_as_invalid(): void
    {
        Queue::fake();
        $this->setThresholdBytes(0); // would otherwise be optimised
        $this->fakeModelTools($this->inspectReport(report: [
            'validator' => ['errors' => 2, 'messages' => [['severity' => 'error', 'code' => 'ACCESSOR_MIN_MISMATCH', 'message' => 'Declared minimum is wrong.', 'pointer' => '/accessors/0/min/0']]],
        ]));

        $this->upload()->assertSessionHas('status', fn ($message) => str_contains($message, 'failed validation'));

        $model = VehicleModel::sole();
        $this->assertSame(VehicleModel::STATUS_INVALID, $model->status);
        $this->assertSame(2, $model->validator_errors);
        $this->assertSame(0, ModelOptimization::count());
        Queue::assertNothingPushed();

        $this->asAdmin()->get(route('admin.models.show', self::DB12))
            ->assertSee('The glTF validator found 2 error(s)')
            ->assertSee('ACCESSOR_MIN_MISMATCH')
            ->assertSee('not optimised, because it failed validation.')
            ->assertDontSee('data-preview="', false);

        $this->approve($model)->assertSessionHasErrors('model');
        $this->assertSame(VehicleModel::STATUS_INVALID, $model->fresh()->status);
    }

    public function test_validation_rejects_unsupported_required_extensions_and_empty_scenes(): void
    {
        $this->fakeModelTools($this->inspectReport(['extensionsRequired' => ['KHR_texture_basisu']]));
        $this->upload();
        $this->assertStringContainsString('KHR_texture_basisu', VehicleModel::sole()->validation_error);

        VehicleModel::query()->delete();
        $this->fakeModelTools($this->inspectReport(['triangles' => 0]));
        $this->upload();
        $this->assertSame('The model contains no scene with visible geometry.', VehicleModel::sole()->validation_error);

        VehicleModel::query()->delete();
        $this->fakeModelTools(['ok' => false, 'error' => 'node crashed']);
        $this->upload();
        $this->assertSame(VehicleModel::STATUS_INVALID, VehicleModel::sole()->status);

        VehicleModel::query()->delete();
        $this->fakeModelTools($this->inspectReport(['extensionsRequired' => ['EXT_meshopt_compression', 'KHR_mesh_quantization', 'KHR_draco_mesh_compression']]));
        $this->upload();
        $this->assertSame(VehicleModel::STATUS_AWAITING_APPROVAL, VehicleModel::sole()->status); // decodable by the site
    }

    public function test_node_gets_the_windows_variables_it_needs_and_errors_are_short(): void
    {
        // php artisan serve passes only a few environment variables to PHP;
        // Node.js on Windows cannot start without SystemRoot (found in Stage 7D testing).
        $crash = "#  C:\\windows\\system32\\cmd.exe[1]: node::Init at src\\node.cc:1221\n#  Assertion failed: ncrypto::CSPRNG(nullptr, 0)\n\n----- Native stack trace -----\n 1: 00007FF6 DSA_meth_get_flags";
        Process::fake(fn () => Process::result('', $crash, 134));

        $this->upload();

        Process::assertRan(fn (PendingProcess $process) => PHP_OS_FAMILY !== 'Windows'
            || (! empty($process->environment['SystemRoot']) && ! empty($process->environment['TEMP'])));
        $this->assertSame(
            'The validation tool could not check this file: #  Assertion failed: ncrypto::CSPRNG(nullptr, 0).',
            VehicleModel::sole()->validation_error,
        );
    }

    // ------------------------------------------------------- optimisation

    public function test_a_manual_optimisation_uses_the_chosen_profile(): void
    {
        Queue::fake();
        $model = $this->makeModel();

        $this->asAdmin()->post(route('admin.models.optimize', [self::DB12, $model]), ['profile' => 'performance', 'texture' => 1024, 'geometry' => 50, 'compression' => 'meshopt'])
            ->assertSessionHasNoErrors();

        $run = ModelOptimization::sole();
        $this->assertSame(['manual', 'performance', 1024, 50, 'meshopt'], [$run->trigger, $run->profile, $run->texture_size, $run->geometry_percent, $run->compression]);
        $this->assertSame($this->admin()->id, $run->user_id);
        Queue::assertPushed(OptimizeVehicleModel::class);
    }

    public function test_changed_advanced_values_are_recorded_as_custom(): void
    {
        Queue::fake();
        $model = $this->makeModel();

        $this->asAdmin()->post(route('admin.models.optimize', [self::DB12, $model]), ['profile' => 'balanced', 'texture' => 4096, 'geometry' => 100, 'compression' => 'draco']);

        $run = ModelOptimization::sole();
        $this->assertSame(['custom', 4096, 100, 'draco'], [$run->profile, $run->texture_size, $run->geometry_percent, $run->compression]);
    }

    public function test_optimisation_settings_are_validated(): void
    {
        Queue::fake();
        $model = $this->makeModel();
        $valid = ['profile' => 'balanced', 'texture' => 2048, 'geometry' => 75, 'compression' => 'meshopt'];

        foreach ([['profile' => 'ultra'], ['texture' => 3000], ['geometry' => 5], ['geometry' => 101], ['compression' => 'zip']] as $change) {
            $this->asAdmin()->post(route('admin.models.optimize', [self::DB12, $model]), [...$valid, ...$change])
                ->assertSessionHasErrors(array_keys($change));
        }
        $this->assertSame(0, ModelOptimization::count());
    }

    public function test_an_optimisation_cannot_start_twice_or_from_an_invalid_model_or_a_copy(): void
    {
        Queue::fake();
        $settings = ['profile' => 'balanced', 'texture' => 2048, 'geometry' => 75, 'compression' => 'meshopt'];
        $model = $this->makeModel();
        $this->asAdmin()->post(route('admin.models.optimize', [self::DB12, $model]), $settings);
        $this->asAdmin()->post(route('admin.models.optimize', [self::DB12, $model]), $settings)
            ->assertSessionHasErrors(['model' => 'This model is already being optimised.']);

        $invalid = $this->makeModel(attributes: ['status' => VehicleModel::STATUS_INVALID]);
        $this->asAdmin()->post(route('admin.models.optimize', [self::DB12, $invalid]), $settings)->assertSessionHasErrors('model');

        $copy = $this->makeModel(attributes: ['kind' => VehicleModel::KIND_OPTIMIZED, 'source' => VehicleModel::SOURCE_OPTIMIZATION]);
        $this->asAdmin()->post(route('admin.models.optimize', [self::DB12, $copy]), $settings)->assertSessionHasErrors('model');

        $this->assertSame(1, ModelOptimization::count());
    }

    public function test_a_successful_run_creates_a_separate_validated_copy(): void
    {
        $model = $this->makeModel();
        $originalBytes = Storage::disk('uploads')->get(substr($model->path, 8));
        $this->fakeModelTools(shrinkTo: 1024);

        // QUEUE_CONNECTION is "sync" in phpunit.xml: the job runs immediately.
        $this->asAdmin()->post(route('admin.models.optimize', [self::DB12, $model]), ['profile' => 'balanced', 'texture' => 2048, 'geometry' => 75, 'compression' => 'meshopt']);

        $run = ModelOptimization::sole();
        $this->assertSame(ModelOptimization::STATUS_SUCCEEDED, $run->status);
        $copy = $run->resultModel;
        $this->assertSame(VehicleModel::KIND_OPTIMIZED, $copy->kind);
        $this->assertSame($model->id, $copy->parent_id);
        $this->assertSame(VehicleModel::STATUS_AWAITING_APPROVAL, $copy->status); // never approved or published automatically
        $this->assertMatchesRegularExpression('#^uploads/models/aston-martin-db12/optimized/[A-Za-z0-9]{40}\.glb$#', $copy->path);
        $this->assertSame('model-optimized.glb', $copy->original_filename);
        $this->assertSame(1024, $copy->size_bytes);
        $this->assertSame(1024, $run->size_after);                  // measured from the file
        $this->assertSame($model->size_bytes, $run->size_before);
        $this->assertSame(2, $run->textures_resized);
        $this->assertNotNull($run->finished_at);
        $this->assertNull($this->settings()->published_model_id);

        // The original is unchanged, and the copy was checked independently.
        $this->assertSame($originalBytes, Storage::disk('uploads')->get(substr($model->path, 8)));
        $inspected = collect($this->toolCalls)->filter(fn ($command) => in_array('scripts/gltf/inspect.mjs', $command, true));
        $this->assertTrue($inspected->contains(fn ($command) => end($command) === Storage::disk('uploads')->path(substr($copy->path, 8))));

        // The page shows original size, optimised size and reduction.
        $reduction = number_format((1 - 1024 / $model->size_bytes) * 100, 1); // 50.0
        $this->asAdmin()->get(route('admin.models.show', self::DB12))
            ->assertSee('Optimised copy')
            ->assertSee($reduction.' % smaller')
            ->assertSee('Completed');
    }

    public function test_a_failed_run_keeps_the_original_and_the_published_model(): void
    {
        $live = $this->makeModel(attributes: ['status' => VehicleModel::STATUS_APPROVED]);
        $this->publish($live);
        $model = $this->makeModel();
        $this->fakeModelTools(optimize: function (array $command, $argument) {
            file_put_contents($argument('--output').'.partial', 'half-written');

            return ['ok' => false, 'error' => 'out of memory'];
        });

        $this->asAdmin()->post(route('admin.models.optimize', [self::DB12, $model]), ['profile' => 'balanced', 'texture' => 2048, 'geometry' => 75, 'compression' => 'meshopt']);

        $run = ModelOptimization::sole();
        $this->assertSame(ModelOptimization::STATUS_FAILED, $run->status);
        $this->assertStringContainsString('out of memory', $run->error);
        $this->assertNull($run->result_model_id);
        $this->assertSame(2, VehicleModel::count());                         // no copy row
        $this->assertSame([], Storage::disk('uploads')->files('models/aston-martin-db12/optimized')); // no leftovers
        $this->assertTrue($model->fresh()->isValid());
        $this->assertSame($live->id, $this->settings()->published_model_id);

        // It can be retried.
        $this->fakeModelTools();
        $this->asAdmin()->post(route('admin.models.optimize', [self::DB12, $model]), ['profile' => 'balanced', 'texture' => 2048, 'geometry' => 75, 'compression' => 'meshopt'])
            ->assertSessionHasNoErrors();
        $this->assertSame(ModelOptimization::STATUS_SUCCEEDED, ModelOptimization::latest('id')->first()->status);
    }

    public function test_an_output_that_fails_validation_is_deleted(): void
    {
        $model = $this->makeModel();
        $this->fakeModelTools(fn (string $file) => str_contains($file, 'optimized')
            ? $this->inspectReport(report: ['validator' => ['errors' => 1]])
            : $this->inspectReport());

        $this->asAdmin()->post(route('admin.models.optimize', [self::DB12, $model]), ['profile' => 'balanced', 'texture' => 2048, 'geometry' => 75, 'compression' => 'meshopt']);

        $run = ModelOptimization::sole();
        $this->assertSame(ModelOptimization::STATUS_FAILED, $run->status);
        $this->assertStringContainsString('The optimised file failed validation', $run->error);
        $this->assertSame([], Storage::disk('uploads')->files('models/aston-martin-db12/optimized'));
        $this->assertSame(1, VehicleModel::count());
    }

    public function test_a_run_fails_if_the_original_changed_or_no_file_was_written(): void
    {
        $model = $this->makeModel();
        Storage::disk('uploads')->put(substr($model->path, 8), $this->glb(1024)); // changed behind our back
        $this->asAdmin()->post(route('admin.models.optimize', [self::DB12, $model]), ['profile' => 'balanced', 'texture' => 2048, 'geometry' => 75, 'compression' => 'meshopt']);
        $this->assertStringContainsString('missing or has changed', ModelOptimization::sole()->error);

        $other = $this->makeModel();
        $this->fakeModelTools(optimize: fn () => ['ok' => true, 'steps' => []]);
        $this->asAdmin()->post(route('admin.models.optimize', [self::DB12, $other]), ['profile' => 'balanced', 'texture' => 2048, 'geometry' => 75, 'compression' => 'meshopt']);
        $this->assertStringContainsString('wrote no file', ModelOptimization::latest('id')->first()->error);
    }

    public function test_interrupted_runs_are_marked_failed_and_can_be_retried(): void
    {
        $model = $this->makeModel();
        $stuck = $model->optimizations()->create([
            'trigger' => 'manual', 'profile' => 'balanced', 'texture_size' => 2048, 'geometry_percent' => 75, 'compression' => 'meshopt',
            'status' => ModelOptimization::STATUS_RUNNING, 'started_at' => now()->subHour(),
        ]);
        $waiting = $model->optimizations()->create([
            'trigger' => 'manual', 'profile' => 'balanced', 'texture_size' => 2048, 'geometry_percent' => 75, 'compression' => 'meshopt',
            'status' => ModelOptimization::STATUS_QUEUED,
        ]);

        $this->asAdmin()->getJson(route('admin.models.status', self::DB12))->assertOk()
            ->assertJson(['pending' => 1, 'signature' => "{$stuck->id}:failed,{$waiting->id}:queued"]);

        $this->assertStringContainsString('Interrupted', $stuck->fresh()->error);
        $this->assertSame(ModelOptimization::STATUS_QUEUED, $waiting->fresh()->status); // a queued run is just waiting
    }

    public function test_the_job_only_runs_queued_runs_and_records_crashes(): void
    {
        $model = $this->makeModel();
        $run = $model->optimizations()->create([
            'trigger' => 'manual', 'profile' => 'balanced', 'texture_size' => 2048, 'geometry_percent' => 75, 'compression' => 'meshopt',
            'status' => ModelOptimization::STATUS_FAILED,
        ]);
        (new OptimizeVehicleModel($run->id))->handle(app(ModelLibrary::class));
        $this->assertSame([], $this->toolCalls); // already handled: nothing done
        (new OptimizeVehicleModel(999999))->handle(app(ModelLibrary::class)); // deleted meanwhile: no error

        $run->update(['status' => ModelOptimization::STATUS_RUNNING, 'started_at' => now()]);
        (new OptimizeVehicleModel($run->id))->failed(new \RuntimeException('worker timed out'));
        $this->assertSame(ModelOptimization::STATUS_FAILED, $run->fresh()->status);
        $this->assertStringContainsString('worker timed out', $run->fresh()->error);
    }

    // -------------------------------------------------------- cancelling

    /** A run row in the given state, for the cancellation tests. */
    private function makeRun(VehicleModel $model, string $status, array $attributes = []): ModelOptimization
    {
        return $model->optimizations()->create([
            'trigger' => 'manual', 'profile' => 'balanced', 'texture_size' => 2048, 'geometry_percent' => 75,
            'compression' => 'meshopt', 'status' => $status, 'size_before' => $model->size_bytes, ...$attributes,
        ]);
    }

    public function test_a_queued_run_can_be_cancelled_and_nothing_else_changes(): void
    {
        $model = $this->makeModel();
        $bytes = Storage::disk('uploads')->get(substr($model->path, 8));
        $run = $this->makeRun($model, ModelOptimization::STATUS_QUEUED);

        $this->asAdmin()->post(route('admin.models.cancel', [self::DB12, $run]))
            ->assertRedirect(route('admin.models.show', self::DB12))
            ->assertSessionHas('status', 'Optimisation cancelled. Nothing was changed: the model and the website are exactly as before.');

        $run->refresh();
        $this->assertSame(ModelOptimization::STATUS_CANCELLED, $run->status);
        $this->assertSame('Cancelled', $run->statusLabel());
        $this->assertNull($run->started_at);                       // never started
        $this->assertNull($run->result_model_id);
        $this->assertSame(1, VehicleModel::count());               // the model stays
        $this->assertSame(VehicleModel::STATUS_AWAITING_APPROVAL, $model->fresh()->status);
        $this->assertSame($bytes, Storage::disk('uploads')->get(substr($model->path, 8)));
        $this->assertNull($this->settings()->published_model_id);
        $this->assertDatabaseHas('admin_activities', ['action' => 'cancelled an optimisation for']);

        // If a worker picks the job up later, it does nothing.
        (new OptimizeVehicleModel($run->id))->handle(app(ModelLibrary::class));
        $this->assertSame([], $this->toolCalls);
        $this->assertSame(ModelOptimization::STATUS_CANCELLED, $run->fresh()->status);
        $this->assertSame([], Storage::disk('uploads')->files('models/aston-martin-db12/optimized'));
    }

    public function test_a_run_that_has_started_or_finished_cannot_be_cancelled(): void
    {
        $model = $this->makeModel();
        foreach ([ModelOptimization::STATUS_RUNNING, ModelOptimization::STATUS_SUCCEEDED, ModelOptimization::STATUS_FAILED, ModelOptimization::STATUS_CANCELLED] as $status) {
            $run = $this->makeRun($model, $status, ['started_at' => now()]);

            $this->asAdmin()->post(route('admin.models.cancel', [self::DB12, $run]))
                ->assertSessionHasErrors(['model' => 'Only an optimisation that is still waiting in the queue can be cancelled. This one has already started or finished.']);
            $this->assertSame($status, $run->fresh()->status, $status);
        }
    }

    public function test_a_run_cancelled_just_before_the_worker_starts_is_skipped(): void
    {
        $model = $this->makeModel();
        $run = $this->makeRun($model, ModelOptimization::STATUS_QUEUED);
        $stale = ModelOptimization::find($run->id);      // what a worker loaded a moment earlier
        app(ModelLibrary::class)->cancel($run, $this->admin());

        app(ModelLibrary::class)->runOptimization($stale); // the worker continues with its old copy

        $this->assertSame([], $this->toolCalls);
        $this->assertSame(ModelOptimization::STATUS_CANCELLED, $run->fresh()->status);
    }

    public function test_a_run_of_another_vehicle_cannot_be_cancelled_through_this_vehicle(): void
    {
        $run = $this->makeRun($this->makeModel('bmw-m5'), ModelOptimization::STATUS_QUEUED);
        $user = User::factory()->create(['is_admin' => false]);

        $this->asAdmin()->post(route('admin.models.cancel', [self::DB12, $run]))->assertNotFound();
        $this->actingAs($user)->post(route('admin.models.cancel', ['bmw-m5', $run]))->assertForbidden();
        $this->post(route('admin.models.cancel', ['bmw-m5', $run]));
        $this->assertSame(ModelOptimization::STATUS_QUEUED, $run->fresh()->status);
    }

    public function test_after_cancelling_a_new_run_can_be_started_and_it_is_not_a_failure(): void
    {
        Queue::fake();
        $this->setThresholdBytes(1024);
        $model = $this->makeModel();
        $run = $this->makeRun($model, ModelOptimization::STATUS_QUEUED);
        $this->asAdmin()->post(route('admin.models.cancel', [self::DB12, $run]));

        $this->assertSame(0, app(ModelLibrary::class)->dashboardCounts()['failed']);
        $this->asAdmin()->post(route('admin.models.optimize', [self::DB12, $model]), ['profile' => 'high_quality', 'texture' => 4096, 'geometry' => 100, 'compression' => 'meshopt'])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, ModelOptimization::count());
    }

    // ---------------------------------------------- approve, reject, publish

    public function test_approval_needs_a_successful_preview(): void
    {
        $model = $this->makeModel();

        $this->asAdmin()->post(route('admin.models.approve', [self::DB12, $model]), ['previewed' => '0'])
            ->assertSessionHasErrors(['previewed' => 'Preview the model in the 3D viewer before approving it.']);
        $this->assertSame(VehicleModel::STATUS_AWAITING_APPROVAL, $model->fresh()->status);

        $this->approve($model)->assertSessionHasNoErrors();
        $model->refresh();
        $this->assertSame(VehicleModel::STATUS_APPROVED, $model->status);
        $this->assertSame($this->admin()->id, $model->approved_by);
        $this->assertNull($this->settings()->published_model_id); // approved is not published
    }

    public function test_only_an_approved_model_can_be_published(): void
    {
        $model = $this->makeModel();
        $this->publish($model)->assertSessionHasErrors('model');
        $this->assertNull($this->settings()->published_model_id);

        $this->approve($model);
        $this->publish($model)->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertSame($model->id, $this->settings()->published_model_id);
        $this->assertDatabaseHas('admin_activities', ['action' => 'published a 3D model of']);
    }

    public function test_a_file_that_changed_after_validation_cannot_be_published(): void
    {
        $model = $this->makeModel(attributes: ['status' => VehicleModel::STATUS_APPROVED]);
        Storage::disk('uploads')->put(substr($model->path, 8), $this->glb(1024));

        $this->publish($model)->assertSessionHasErrors('model');
        $this->assertNull($this->settings()->published_model_id);
    }

    public function test_replacing_rolling_back_and_unpublishing(): void
    {
        $first = $this->makeModel(attributes: ['status' => VehicleModel::STATUS_APPROVED]);
        $second = $this->makeModel(attributes: ['status' => VehicleModel::STATUS_APPROVED]);

        $this->publish($first);
        $this->publish($second); // replaces; the first is kept for rollback
        $this->assertSame([$second->id, $first->id], [$this->settings()->published_model_id, $this->settings()->previous_model_id]);

        $this->asAdmin()->post(route('admin.models.rollback', self::DB12))->assertSessionHasNoErrors();
        $this->assertSame([$first->id, $second->id], [$this->settings()->published_model_id, $this->settings()->previous_model_id]);

        $this->asAdmin()->post(route('admin.models.unpublish', self::DB12))->assertSessionHasNoErrors();
        $this->assertSame([null, $first->id], [$this->settings()->published_model_id, $this->settings()->previous_model_id]);
        $this->asAdmin()->post(route('admin.models.rollback', self::DB12));
        $this->assertSame($first->id, $this->settings()->published_model_id);
    }

    public function test_rollback_needs_a_previous_approved_model(): void
    {
        $this->asAdmin()->post(route('admin.models.rollback', self::DB12))->assertSessionHasErrors(['model' => 'There is no previous model to roll back to.']);
    }

    public function test_the_published_model_cannot_be_rejected_or_deleted(): void
    {
        $model = $this->makeModel(attributes: ['status' => VehicleModel::STATUS_APPROVED]);
        $this->publish($model);

        $this->asAdmin()->post(route('admin.models.reject', [self::DB12, $model]))->assertSessionHasErrors('model');
        $this->asAdmin()->delete(route('admin.models.destroy', [self::DB12, $model]))->assertSessionHasErrors('model');

        $this->assertSame(VehicleModel::STATUS_APPROVED, $model->fresh()->status);
        Storage::disk('uploads')->assertExists(substr($model->path, 8));
    }

    public function test_rejecting_a_model(): void
    {
        $model = $this->makeModel();
        $this->asAdmin()->post(route('admin.models.reject', [self::DB12, $model]))->assertSessionHasNoErrors();

        $this->assertSame(VehicleModel::STATUS_REJECTED, $model->fresh()->status);
        $this->publish($model->fresh())->assertSessionHasErrors('model');
    }

    // ---------------------------------------------------------- deletion

    public function test_deleting_an_upload_removes_its_file_and_its_copies(): void
    {
        $model = $this->makeModel();
        $this->asAdmin()->post(route('admin.models.optimize', [self::DB12, $model]), ['profile' => 'balanced', 'texture' => 2048, 'geometry' => 75, 'compression' => 'meshopt']);
        $copy = VehicleModel::where('kind', VehicleModel::KIND_OPTIMIZED)->sole();

        $this->asAdmin()->delete(route('admin.models.destroy', [self::DB12, $model]))->assertSessionHasNoErrors();

        $this->assertSame(0, VehicleModel::count());
        $this->assertSame(0, ModelOptimization::count()); // the history follows by cascade
        Storage::disk('uploads')->assertMissing(substr($model->path, 8));
        Storage::disk('uploads')->assertMissing(substr($copy->path, 8));
    }

    public function test_removing_a_registration_keeps_the_registered_file(): void
    {
        $this->useTemporaryPublic();
        $path = $this->putPublicModel('models/vehicles/db12.glb', $bytes = $this->glb());
        $this->asAdmin()->post(route('admin.models.register', self::DB12), ['path' => $path]);

        $this->asAdmin()->delete(route('admin.models.destroy', [self::DB12, VehicleModel::sole()]))
            ->assertSessionHas('status', 'Registration removed. The file itself stays in public/models.');

        $this->assertSame(0, VehicleModel::count());
        $this->assertSame($bytes, file_get_contents(public_path($path)));
    }

    public function test_a_model_kept_for_rollback_or_with_a_copy_in_use_cannot_be_deleted(): void
    {
        $original = $this->makeModel();
        $this->asAdmin()->post(route('admin.models.optimize', [self::DB12, $original]), ['profile' => 'balanced', 'texture' => 2048, 'geometry' => 75, 'compression' => 'meshopt']);
        $copy = VehicleModel::where('kind', VehicleModel::KIND_OPTIMIZED)->sole();
        $this->approve($copy);
        $this->publish($copy);

        $this->asAdmin()->delete(route('admin.models.destroy', [self::DB12, $original]))->assertSessionHasErrors('model');

        $other = $this->makeModel(attributes: ['status' => VehicleModel::STATUS_APPROVED]);
        $this->publish($other); // $copy becomes the rollback target
        $this->asAdmin()->delete(route('admin.models.destroy', [self::DB12, $copy]))->assertSessionHasErrors('model');
        $this->assertSame(3, VehicleModel::count());
    }

    public function test_a_model_of_another_vehicle_cannot_be_reached_through_this_vehicle(): void
    {
        $model = $this->makeModel('bmw-m5', ['status' => VehicleModel::STATUS_APPROVED]);

        $this->asAdmin()->post(route('admin.models.publish', [self::DB12, $model]))->assertNotFound();
        $this->asAdmin()->delete(route('admin.models.destroy', [self::DB12, $model]))->assertNotFound();
        $this->assertSame(1, VehicleModel::count());
    }

    public function test_deleting_a_vehicle_deletes_its_managed_model_files_only(): void
    {
        $this->useTemporaryPublic();
        $registered = $this->putPublicModel('models/vehicles/m5.glb', $bytes = $this->glb());
        $this->asAdmin()->post(route('admin.models.register', 'bmw-m5'), ['path' => $registered]);
        $uploaded = $this->makeModel('bmw-m5');

        $this->asAdmin()->delete(route('admin.vehicles.destroy', 'bmw-m5'))->assertRedirect(route('admin.vehicles.index'));

        $this->assertSame(0, VehicleModel::count());
        Storage::disk('uploads')->assertMissing(substr($uploaded->path, 8));
        $this->assertSame($bytes, file_get_contents(public_path($registered)));
    }

    public function test_the_page_offers_cancel_only_while_queued_and_warns_about_an_idle_worker(): void
    {
        $model = $this->makeModel();
        $run = $this->makeRun($model, ModelOptimization::STATUS_QUEUED);

        $this->asAdmin()->get(route('admin.models.show', self::DB12))
            ->assertSee('Processing')
            ->assertSee('Waiting to start')
            ->assertSee('action="'.route('admin.models.cancel', [self::DB12, $run]).'"', false)
            ->assertDontSee('data-idle-worker', false); // just queued: no warning yet

        $this->travel(2)->minutes();
        $this->asAdmin()->get(route('admin.models.show', self::DB12))
            ->assertSee('data-idle-worker', false)
            ->assertSee('no queue worker seems to be running');

        $run->update(['status' => ModelOptimization::STATUS_RUNNING, 'started_at' => now()]);
        $this->asAdmin()->get(route('admin.models.show', self::DB12))
            ->assertSee('Optimising')
            ->assertSee('A running optimisation cannot be cancelled')
            ->assertDontSee(route('admin.models.cancel', [self::DB12, $run]));
    }

    public function test_the_jesko_fallback_is_distinguished_from_a_missing_file(): void
    {
        $this->asAdmin()->get(route('admin.models.show', self::JESKO))
            ->assertSee('Shows the existing public model file (not managed here yet).')
            ->assertDontSee('Model file missing');

        config(['vehicle_3d.experiences.koenigsegg-jesko.model' => 'models/jesko/missing.glb']);
        $this->asAdmin()->get(route('admin.models.show', self::JESKO))->assertSee('Model file missing: the 3D experience cannot load.');
        $this->asAdmin()->get(route('admin.models.index'))->assertSee('Website model file missing');
    }

    public function test_each_model_card_names_its_next_step(): void
    {
        $model = $this->makeModel();
        $page = fn () => $this->asAdmin()->get(route('admin.models.show', self::DB12));

        $page()->assertSee('Next: preview it.')->assertSee('href="#model-'.$model->id.'"', false);
        $this->approve($model);
        $page()->assertSee('Next: publish it.')->assertSee('Publish the approved model.');
        $this->publish($model);
        $page()->assertSee('This model is live.')->assertSee('Published')->assertSee('Roll back or unpublish');
    }

    public function test_a_vehicle_with_a_published_copy_reads_published_while_its_original_waits(): void
    {
        $original = $this->makeModel();       // never approved
        $copy = $this->makeModel(attributes: ['kind' => VehicleModel::KIND_OPTIMIZED, 'source' => VehicleModel::SOURCE_OPTIMIZATION, 'status' => VehicleModel::STATUS_APPROVED]);
        $copy->parent()->associate($original)->save();
        $this->publish($copy);

        $this->asAdmin()->get(route('admin.models.show', self::DB12))
            ->assertSee('data-model-status>Published<', false)
            ->assertSee('Published. Another model is waiting for review (optional).');
        $this->asAdmin()->get(route('admin.models.index'))->assertSee('Published · 1')->assertSee('Needs review · 0');
    }

    public function test_the_preview_has_an_environment_lighting_control_starting_at_half(): void
    {
        $this->makeModel();

        $this->asAdmin()->get(route('admin.models.show', self::DB12))
            ->assertSee('Environment intensity')
            ->assertSee('type="range" min="0" max="1" step="0.05" value="0.5"', false)
            ->assertSee('data-viewer-environment-value>0.50</output>', false)
            ->assertSee('data-viewer-environment-reset>Reset</button>', false);

        // The default is applied where the preview's scene is created, and only there.
        $viewer = file_get_contents(resource_path('js/admin/model-viewer.js'));
        $this->assertStringContainsString('export const DEFAULT_ENVIRONMENT_INTENSITY = 0.5;', $viewer);
        $this->assertStringContainsString('scene.environmentIntensity = initialEnvironmentIntensity;', $viewer);
        $this->assertStringContainsString('renderer.toneMapping = THREE.ACESFilmicToneMapping;', $viewer); // unchanged
        $this->assertStringNotContainsString('toneMappingExposure', $viewer);
    }

    // ------------------------------------------------------------ framing

    public function test_the_framing_form_saves_overrides_and_empty_fields_use_the_preset(): void
    {
        $this->asAdmin()->put(route('admin.models.framing', self::DB12), [
            'preset' => 'sedan', 'scale' => '1.25', 'rotation_y' => '-12.5', 'camera_distance' => '',
        ])->assertSessionHasNoErrors()->assertSessionHas('status');

        $settings = $this->settings();
        $this->assertSame('sedan', $settings->preset);
        $this->assertSame(1.25, $settings->scale);
        $this->assertSame(-12.5, $settings->rotation_y);
        $this->assertNull($settings->camera_distance);

        $framing = app(\App\Services\Vehicle3DService::class)->framing($settings);
        $this->assertSame(1.25, $framing['scale']);
        $this->assertSame(9.3, $framing['cameraDistance']); // from the sedan preset
        $this->assertSame([0.0, -12.5, 0.0], $framing['rotation']);
        $this->assertDatabaseHas('admin_activities', ['action' => 'updated the 3D framing of']);
    }

    public function test_the_framing_form_is_validated(): void
    {
        foreach ([['preset' => 'spaceship'], ['scale' => '0'], ['field_of_view' => '200'], ['position_x' => 'left']] as $change) {
            $this->asAdmin()->put(route('admin.models.framing', self::DB12), ['preset' => 'sedan', ...$change])
                ->assertSessionHasErrors(array_keys($change));
        }
        $this->assertSame('coupe', $this->settings()->preset); // unchanged (the DB12's original preset)
    }

    public function test_the_scale_accepts_three_decimals_and_keeps_its_limits(): void
    {
        $before = \App\Models\Vehicle3DSetting::where('vehicle_id', '!=', $this->vehicle()->id)->orderBy('id')->get()->toArray();

        // The field allows 3 decimals (step 0.001), e.g. a model exported in other units.
        $this->asAdmin()->get(route('admin.models.show', self::DB12))
            ->assertSee('name="scale" type="number" step="0.001"', false);

        $this->asAdmin()->put(route('admin.models.framing', self::DB12), ['preset' => 'coupe', 'scale' => '0.064'])->assertSessionHasNoErrors();

        $this->assertSame('0.064', (string) \Illuminate\Support\Facades\DB::table('vehicle_3d_settings')->where('vehicle_id', $this->vehicle()->id)->value('scale')); // stored exactly
        $this->assertSame(0.064, $this->settings()->scale);                                                       // read back exactly
        $this->assertSame(0.064, app(\App\Services\Vehicle3DService::class)->framing($this->settings())['scale']); // what the studio gets
        $this->asAdmin()->get(route('admin.models.show', self::DB12))->assertSee('value="0.064"', false);

        // The limits are unchanged (0.01–100).
        foreach (['0.009', '100.001', '0'] as $outside) {
            $this->asAdmin()->put(route('admin.models.framing', self::DB12), ['preset' => 'coupe', 'scale' => $outside])->assertSessionHasErrors('scale');
        }
        foreach (['0.01', '100'] as $edge) {
            $this->asAdmin()->put(route('admin.models.framing', self::DB12), ['preset' => 'coupe', 'scale' => $edge])->assertSessionHasNoErrors();
        }

        // No other vehicle's framing changed.
        $this->assertSame($before, \App\Models\Vehicle3DSetting::where('vehicle_id', '!=', $this->vehicle()->id)->orderBy('id')->get()->toArray());
    }

    public function test_the_jesko_framing_cannot_be_changed_here(): void
    {
        $this->asAdmin()->put(route('admin.models.framing', self::JESKO), ['preset' => 'suv'])->assertSessionHas('error');
        $this->assertNull($this->vehicle(self::JESKO)->threeDSettings()->first());
    }

    // ------------------------------------------------- public studio lighting

    private function studioJson(string $slug): array
    {
        $html = $this->get(route('vehicles.show', $slug))->assertOk()->getContent();
        $this->assertSame(1, preg_match('#<script type="application/json" data-studio-config>(.*?)</script>#s', $html, $match));

        return json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_every_vehicle_starts_with_the_default_lighting(): void
    {
        $this->assertSame(0, \App\Models\Vehicle3DSetting::whereNotNull('reflection_brightness')->count()); // NULL everywhere
        $this->assertEquals(1.0, $this->studioJson(self::DB12)['reflectionBrightness']);

        $this->asAdmin()->get(route('admin.models.show', self::DB12))
            ->assertSee('Public studio lighting')
            ->assertSee('type="range" autocomplete="off"', false)
            ->assertSee('min="0.25" max="2.5" step="0.05" value="1"', false)
            ->assertSee('data-lighting-value>1.00× · 0.42–0.50</output>', false)
            ->assertSee('>Default</span>', false);
    }

    public function test_each_vehicle_keeps_its_own_lighting_and_reset_restores_null(): void
    {
        $this->asAdmin()->put(route('admin.models.lighting', self::DB12), ['action' => 'save', 'reflection_brightness' => '1.5'])
            ->assertSessionHasNoErrors()->assertSessionHas('status', 'Lighting saved (1.50×). The website uses it immediately.');
        $this->asAdmin()->put(route('admin.models.lighting', 'bmw-m3-competition'), ['action' => 'save', 'reflection_brightness' => '0.7']);

        $this->assertSame(1.5, $this->settings()->reflection_brightness);
        $this->assertSame(0.7, $this->settings('bmw-m3-competition')->reflection_brightness);
        $this->assertSame(1.5, $this->studioJson(self::DB12)['reflectionBrightness']);
        $this->assertSame(0.7, $this->studioJson('bmw-m3-competition')['reflectionBrightness']);
        $this->assertEquals(1.0, $this->studioJson('porsche-911-carrera')['reflectionBrightness']); // untouched
        $this->asAdmin()->get(route('admin.models.show', self::DB12))
            ->assertSee('data-lighting-value>1.50× · 0.63–0.75</output>', false)
            ->assertSee('>Custom</span>', false);

        // Resetting the BMW stores NULL (not 1.00) and leaves the DB12 alone.
        $this->asAdmin()->put(route('admin.models.lighting', 'bmw-m3-competition'), ['action' => 'reset'])
            ->assertSessionHas('status', 'Lighting reset to the default (1.00×). The website uses it immediately.');
        $this->assertNull(\Illuminate\Support\Facades\DB::table('vehicle_3d_settings')->where('vehicle_id', $this->vehicle('bmw-m3-competition')->id)->value('reflection_brightness'));
        $this->assertEquals(1.0, $this->studioJson('bmw-m3-competition')['reflectionBrightness']);
        $this->assertSame(1.5, $this->settings()->reflection_brightness);
        $this->assertDatabaseHas('admin_activities', ['action' => 'updated the public studio lighting of']);

        // Saving lighting changes nothing else about the vehicle's framing.
        $this->assertSame('coupe', $this->settings()->preset);
        $this->assertNull($this->settings()->scale);
    }

    public function test_lighting_values_are_validated(): void
    {
        foreach (['0', '0.2', '2.55', '3', '0.33', 'bright', ''] as $value) {
            $this->asAdmin()->put(route('admin.models.lighting', self::DB12), ['action' => 'save', 'reflection_brightness' => $value])
                ->assertSessionHasErrors('reflection_brightness');
        }
        $this->assertNull($this->settings()->reflection_brightness);

        foreach (['0.25', '2.5', '1', '0.95'] as $value) {
            $this->asAdmin()->put(route('admin.models.lighting', self::DB12), ['action' => 'save', 'reflection_brightness' => $value])->assertSessionHasNoErrors();
            $this->assertSame((float) $value, $this->settings()->reflection_brightness);
        }
    }

    public function test_lighting_is_admin_only_and_not_for_the_jesko(): void
    {
        $this->put(route('admin.models.lighting', self::DB12), ['reflection_brightness' => '2'])->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['is_admin' => false]))
            ->put(route('admin.models.lighting', self::DB12), ['reflection_brightness' => '2'])->assertForbidden();
        $this->assertNull($this->settings()->reflection_brightness);

        $this->asAdmin()->put(route('admin.models.lighting', self::JESKO), ['action' => 'save', 'reflection_brightness' => '2'])->assertSessionHas('error');
        $this->assertNull($this->vehicle(self::JESKO)->threeDSettings()->first());
        $this->asAdmin()->get(route('admin.models.show', self::JESKO))
            ->assertSee('its lighting is authored in')
            ->assertDontSee('Save lighting');

        // Visitors never see the control.
        $this->get(route('vehicles.show', self::DB12))->assertDontSee('Public studio lighting')->assertDontSee('reflection_brightness');
    }

    // ------------------------------------------------------ public pages

    public function test_a_published_model_reaches_the_public_studio_and_unpublishing_reserves_it_again(): void
    {
        $model = $this->makeModel(attributes: ['status' => VehicleModel::STATUS_APPROVED]);
        $this->publish($model);

        $this->get(route('vehicles.show', self::DB12))->assertOk()
            ->assertSee(str_replace('/', '\/', asset($model->path)), false); // inside the studio's JSON

        $this->asAdmin()->post(route('admin.models.unpublish', self::DB12));
        $this->get(route('vehicles.show', self::DB12))->assertDontSee($model->path);
    }

    public function test_a_published_jesko_model_replaces_the_fallback_until_unpublished(): void
    {
        $model = $this->makeModel(self::JESKO, ['status' => VehicleModel::STATUS_APPROVED, 'extensions_required' => 'EXT_meshopt_compression,KHR_mesh_quantization']);
        $this->publish($model);

        $page = fn () => $this->get(route('vehicles.show', self::JESKO))->assertOk()->getContent();
        $this->assertStringContainsString(str_replace('/', '\/', asset($model->path)), $page());
        $this->assertStringNotContainsString('koenigsegg-jesko-attack.glb', $page());

        $this->asAdmin()->post(route('admin.models.unpublish', self::JESKO));
        $this->assertStringContainsString('koenigsegg-jesko-attack.glb', $page());
    }

    public function test_the_draco_decoder_is_served_by_the_site_itself(): void
    {
        $this->assertFileExists(public_path('vendor/draco/draco_decoder.wasm'));
        $this->assertFileExists(public_path('vendor/draco/draco_wasm_wrapper.js'));
        $this->assertStringContainsString("setDecoderPath('/vendor/draco/')", file_get_contents(resource_path('js/three/model-loader.js')));
        $this->assertStringContainsString('setMeshoptDecoder(MeshoptDecoder)', file_get_contents(resource_path('js/three/model-loader.js')));
    }

    // ---------------------------------------------------------- dashboard

    public function test_the_dashboard_counts_the_model_workflow(): void
    {
        Queue::fake();
        $this->setThresholdBytes(1024);
        $this->makeModel();                                                     // awaiting, above the threshold, never optimised
        $failed = $this->makeModel('bmw-m5');                                   // awaiting, its last run failed
        $failed->optimizations()->create(['trigger' => 'automatic', 'profile' => 'balanced', 'texture_size' => 2048, 'geometry_percent' => 75, 'compression' => 'meshopt', 'status' => ModelOptimization::STATUS_FAILED]);
        $this->makeModel(self::JESKO);                                          // experience: never counted as "to optimise"
        $this->makeModel('porsche-911-gt3-rs', ['status' => VehicleModel::STATUS_INVALID]);

        $html = $this->asAdmin()->get(route('admin.dashboard'))->assertOk()->getContent();
        $value = function (string $label) use ($html) {
            preg_match('#<dt class="tech-label text-muted">'.preg_quote($label, '#').'</dt>\s*<dd class="mt-6">\s*<span[^>]*>(\d+)</span>#', $html, $match);

            return $match[1] ?? null;
        };

        $this->assertSame('3', $value('Models awaiting approval'));
        $this->assertSame('2', $value('Models to optimise'));
        $this->assertSame('1', $value('Failed optimisations'));
    }
}
