<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Models\Vehicle;
use App\Models\Vehicle3DSetting;
use App\Models\VehicleModel;
use App\Services\Vehicle3DService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AnalyzerReports;
use Tests\Support\GlbFixtures;
use Tests\TestCase;

/**
 * "Check size" in the Admin Panel (VehicleModelController::checkSize,
 * App\Services\Models\ModelSizeCheck): access, the file's identity, what is
 * shown, and that nothing at all is changed. The measuring script is faked,
 * except in the last test.
 */
class ModelSizeCheckTest extends TestCase
{
    use AnalyzerReports;
    use GlbFixtures;
    use RefreshDatabase;

    protected bool $seed = true;

    private const DBS = 'aston-martin-dbs-superleggera';
    private const CONTINENTAL = 'bentley-continental-gt';
    private const JESKO = 'koenigsegg-jesko';

    private const DBS_SIZE = [8.00844002, 4.74329996, 17.5868607];
    private const CONTINENTAL_SIZE = [0.0559815966, 0.0356769812, 0.122173869];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('uploads');
    }

    private function vehicle(string $slug = self::DBS): Vehicle
    {
        return Vehicle::where('slug', $slug)->firstOrFail();
    }

    private function asAdmin(): static
    {
        return $this->actingAs(User::where('email', config('admin.email'))->firstOrFail());
    }

    private function makeModel(string $slug = self::DBS, array $attributes = [], ?string $bytes = null): VehicleModel
    {
        $bytes ??= $this->boxGlb([['size' => [8, 4.7, 17.6]]]);
        $path = "uploads/models/{$slug}/originals/".uniqid().'.glb';
        Storage::disk('uploads')->put(substr($path, strlen('uploads/')), $bytes);

        return $this->vehicle($slug)->models()->create([
            'kind' => VehicleModel::KIND_ORIGINAL, 'source' => VehicleModel::SOURCE_UPLOADED, 'path' => $path,
            'original_filename' => 'car.glb', 'size_bytes' => strlen($bytes), 'sha256' => hash('sha256', $bytes),
            'status' => VehicleModel::STATUS_APPROVED, 'validated_at' => now(), 'triangle_count' => 12, ...$attributes,
        ]);
    }

    private function absolute(VehicleModel $model): string
    {
        return Storage::disk('uploads')->path(substr($model->path, strlen('uploads/')));
    }

    /** The measuring script reports this size (and the fingerprint of the file it was given). */
    private function fakeAnalyzer(array $size = self::DBS_SIZE, array $warnings = [], ?\Closure $change = null): void
    {
        Process::fake(function (PendingProcess $process) use ($size, $warnings, $change) {
            $this->assertSame('scripts/gltf/analyze.mjs', $process->command[1]);
            $report = $this->analyzerReport($size, $warnings, hash_file('sha256', $process->command[3]));

            return Process::result(json_encode($change ? $change($report, $process) : $report));
        });
    }

    private function check(VehicleModel $model, ?string $slug = null): TestResponse
    {
        return $this->asAdmin()->post(route('admin.models.check-size', [$slug ?? $model->vehicle, $model]));
    }

    /** Every row that must never change, and every vehicle's public studio. */
    private function everything(): array
    {
        $service = app(Vehicle3DService::class);

        return [
            'rows' => collect(['vehicles', 'vehicle_3d_settings', 'vehicle_models', 'model_optimizations', 'admin_activities', 'vehicle_experiences'])
                ->mapWithKeys(fn ($table) => [$table => DB::table($table)->orderBy('id')->get()->toJson()])->all(),
            'studios' => Vehicle::with(['manufacturer', 'threeDSettings.publishedModel', 'experience'])->orderBy('id')->get()
                ->mapWithKeys(fn (Vehicle $vehicle) => [$vehicle->slug => [$service->studioFor($vehicle), $service->experienceFor($vehicle)]])->all(),
            'files' => collect(Storage::disk('uploads')->allFiles())->mapWithKeys(fn ($file) => [$file => hash('sha256', Storage::disk('uploads')->get($file))])->all(),
        ];
    }

    // ------------------------------------------------- the regression vehicles

    public static function regressionVehicles(): array
    {
        return [
            'DBS Superleggera' => [self::DBS, self::DBS_SIZE, ['scale' => 100, 'camera_distance' => 1], '0.267', 'Replace 100 with 0.267; do not multiply them.'],
            'Continental GT' => [self::CONTINENTAL, self::CONTINENTAL_SIZE, ['scale' => 100], '38.47', 'Replace 100 with 38.47; do not multiply them.'],
        ];
    }

    #[DataProvider('regressionVehicles')]
    public function test_the_regression_vehicles_get_their_suggestions_and_nothing_changes(string $slug, array $size, array $saved, string $scale, string $why): void
    {
        $model = $this->makeModel($slug);
        $settings = $this->vehicle($slug)->threeDSettings;
        $settings->update($saved);
        $settings->published_model_id = $model->id;
        $settings->save();
        $target = config('vehicle_3d.calibration.display_lengths')[$settings->preset]; // the preset really assigned
        $this->assertEqualsWithDelta($target / $size[2], (float) $scale, 0.0005);
        $this->fakeAnalyzer($size);
        $before = $this->everything();

        $this->check($model)->assertOk()
            ->assertSee('Size check')
            ->assertSeeInOrder(['Setting', 'Current', 'Suggested', 'Why'])
            ->assertSee('<td class="text-white">'.$scale.'</td>', false)
            ->assertSee($why)
            ->assertSee('<td class="text-white">0.21</td>', false)
            ->assertSee('<td class="text-white">Leave empty (8.8)</td>', false)
            ->assertSee('the camera enters the model')
            ->assertSee("target length {$target} studio units")
            ->assertSee('not a real-world size')
            ->assertSee('file fingerprint '.substr($model->sha256, 0, 12))
            ->assertSee('Nothing was changed.');

        $this->assertSame($before, $this->everything());
        Process::assertRanTimes(fn (PendingProcess $process) => $process->timeout === 30, 1);
    }

    // ---------------------------------------------------------------- access

    public function test_guests_normal_users_and_the_demo_administrator_cannot_start_it(): void
    {
        $this->fakeAnalyzer();
        $model = $this->makeModel();
        $url = route('admin.models.check-size', [self::DBS, $model]);

        $this->post($url)->assertRedirect(route('login'));
        $this->get($url)->assertRedirect(route('login'));

        $user = User::factory()->create(['is_admin' => false]);
        $this->actingAs($user)->post($url)->assertForbidden();
        $this->actingAs($user)->get($url)->assertForbidden();

        $demo = User::factory()->create(['email' => config('admin.demo_email')]);
        $demo->is_admin = true;
        $demo->save();
        $this->actingAs($demo)->from(route('admin.models.show', self::DBS))->post($url)
            ->assertRedirect(route('admin.models.show', self::DBS))
            ->assertSessionHas('error', 'This is a read-only demonstration account: changes are disabled.');
        $this->actingAs($demo)->postJson($url)->assertForbidden();

        Process::assertNothingRan();
    }

    public function test_opening_pages_never_measures_anything(): void
    {
        $this->fakeAnalyzer();
        $model = $this->makeModel();

        $this->asAdmin()->get(route('admin.models.show', self::DBS))->assertOk()
            ->assertSee('Check size')
            ->assertSee('action="'.route('admin.models.check-size', [self::DBS, $model]).'#size-check"', false)
            ->assertDontSee('id="size-check"', false);
        $this->asAdmin()->get(route('admin.models.index'))->assertOk();
        $this->asAdmin()->get(route('admin.models.check-size', [self::DBS, $model]))->assertRedirect(route('admin.models.show', self::DBS));
        $this->get(route('vehicles.show', self::DBS))->assertOk()->assertDontSee('Check size')->assertDontSee('studio units');

        Process::assertNothingRan();
    }

    public function test_it_is_limited_to_ten_a_minute_with_its_own_counter(): void
    {
        $this->fakeAnalyzer();
        $model = $this->makeModel();
        foreach (range(1, 12) as $i) {
            $this->asAdmin()->get(route('search', ['q' => 'a'])); // counted separately
        }

        foreach (range(1, 10) as $i) {
            $this->check($model)->assertOk();
        }
        $this->check($model)->assertTooManyRequests();
        Process::assertRanTimes(fn () => true, 10);

        $this->asAdmin()->get(route('admin.models.show', self::DBS))->assertOk(); // the page itself still works
        $this->travel(61)->seconds();
        $this->check($model)->assertOk();
    }

    public function test_a_model_of_another_vehicle_is_not_found(): void
    {
        $this->fakeAnalyzer();
        $model = $this->makeModel(self::CONTINENTAL);

        $this->check($model, self::DBS)->assertNotFound();
        $this->asAdmin()->post(route('admin.models.check-size', [self::DBS, 999999]))->assertNotFound();
        Process::assertNothingRan();
    }

    public function test_the_jesko_and_invalid_models_are_refused(): void
    {
        $this->fakeAnalyzer();
        $jesko = $this->makeModel(self::JESKO);
        $this->check($jesko)->assertRedirect(route('admin.models.show', self::JESKO))->assertSessionHas('error');
        $this->asAdmin()->get(route('admin.models.show', self::JESKO))->assertOk()->assertDontSee('Check size');

        foreach ([['status' => VehicleModel::STATUS_INVALID], ['validated_at' => null]] as $attributes) {
            $invalid = $this->makeModel(self::DBS, $attributes);
            $this->check($invalid)->assertRedirect(route('admin.models.show', self::DBS))->assertSessionHas('error', 'Only a valid model can be checked.');
        }
        Process::assertNothingRan();
    }

    // -------------------------------------------------------- the exact file

    private function assertNoSuggestions(TestResponse $response, string $reason): void
    {
        $response->assertOk()->assertSee($reason)->assertSee('There are no suggestions.')
            ->assertDontSee('0.267')->assertDontSee('Leave empty')->assertDontSee('do not multiply');
    }

    public function test_a_file_that_changed_or_is_missing_before_the_check_is_not_measured(): void
    {
        $this->fakeAnalyzer();
        $model = $this->makeModel();

        file_put_contents($this->absolute($model), 'x', FILE_APPEND);
        $this->assertNoSuggestions($this->check($model), 'missing or has changed');

        unlink($this->absolute($model));
        $this->assertNoSuggestions($this->check($model), 'missing or has changed');

        Process::assertNothingRan();
    }

    public function test_a_file_that_changes_during_the_check_gives_no_suggestions(): void
    {
        $model = $this->makeModel();
        $this->fakeAnalyzer(change: function (array $report, PendingProcess $process) {
            file_put_contents($process->command[3], 'x', FILE_APPEND); // after it was measured

            return $report;
        });

        $this->assertNoSuggestions($this->check($model), 'missing or has changed');
    }

    public function test_a_report_about_another_file_gives_no_suggestions(): void
    {
        $model = $this->makeModel();
        $this->fakeAnalyzer(change: fn (array $report) => [...$report, 'file' => ['sizeBytes' => 5, 'sha256' => str_repeat('b', 64)]]);

        $this->assertNoSuggestions($this->check($model), 'missing or has changed');
    }

    public function test_a_failed_or_incomplete_measurement_gives_no_suggestions(): void
    {
        $model = $this->makeModel();

        $this->fakeAnalyzer(change: fn () => ['ok' => false, 'error' => 'The file contains no <b>scene</b>.']);
        $this->assertNoSuggestions($this->check($model), 'The file contains no <b>scene</b>.'); // shown as text

        $this->fakeAnalyzer(change: function (array $report) {
            unset($report['units']);

            return $report;
        });
        $this->assertNoSuggestions($this->check($model), 'usable report');
    }

    // --------------------------------------------------------- what is shown

    public function test_low_confidence_shows_reasons_but_no_numbers_to_copy(): void
    {
        $this->fakeAnalyzer(warnings: ['outliers' => 'low']);

        $this->check($this->makeModel())->assertOk()
            ->assertSee('confidence low')
            ->assertSee('Note about outliers.')
            ->assertSee('No suggestion')
            ->assertDontSee('0.267')->assertDontSee('Leave empty')->assertDontSee('do not multiply')
            ->assertDontSee('<td class="text-white">0.21</td>', false);
    }

    public function test_the_result_contains_no_form_and_opens_the_advanced_settings(): void
    {
        $this->fakeAnalyzer();

        $html = $this->check($this->makeModel())->assertOk()->getContent();

        $this->assertSame(1, preg_match('/<section id="size-check".*?<\/section>/s', $html, $section));
        foreach (['<form', '<input', '<button', '<a ', '<script', 'Apply'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $section[0]);
        }
        $this->assertMatchesRegularExpression('/<details class="admin-advanced[^>]*id="advanced"\s+open/', $html);
        $this->assertLessThan(strpos($html, 'id="framing-title"'), strpos($html, 'id="size-check"')); // above the form
        // The form still holds the saved values, not the suggested ones.
        $this->assertStringContainsString('name="scale" type="number" step="0.001" class="admin-field"', preg_replace('/\s+/', ' ', $html));
        $this->assertStringNotContainsString('value="0.267"', $html);
    }

    public function test_an_unpublished_file_is_marked_and_names_are_shown_as_text(): void
    {
        $this->fakeAnalyzer(warnings: ['<script>alert(1)</script>' => 'medium']);

        $this->check($this->makeModel(attributes: ['original_filename' => '<img src=x>.glb']))->assertOk()
            ->assertSee('This file is not the one on the website')
            ->assertSee('<img src=x>.glb')
            ->assertDontSee('<img src=x>', false)
            ->assertDontSee('<script>alert(1)', false);
    }

    public function test_each_model_is_measured_by_itself_and_the_result_is_not_remembered(): void
    {
        $first = $this->makeModel(bytes: $this->boxGlb([['size' => [1, 1, 2]]]));
        $second = $this->makeModel(bytes: $this->boxGlb([['size' => [1, 1, 3]]]));
        $this->fakeAnalyzer(change: fn (array $report, PendingProcess $process) => $this->analyzerReport(
            $report['file']['sha256'] === $first->sha256 ? self::DBS_SIZE : self::CONTINENTAL_SIZE, [], $report['file']['sha256'],
        ));

        $this->check($first)->assertSee('>0.267<', false)->assertDontSee('>38.47<', false);
        $this->check($second)->assertSee('>38.47<', false)->assertDontSee('>0.267<', false);

        $this->assertStringNotContainsString('38.47', json_encode(session()->all()));
        $this->asAdmin()->get(route('admin.models.show', self::DBS))->assertDontSee('Size check')->assertDontSee('38.47');
    }

    public function test_a_vehicle_without_settings_keeps_having_none(): void
    {
        $this->vehicle()->threeDSettings()->delete();
        $this->fakeAnalyzer();

        $this->check($this->makeModel())->assertOk()->assertSee('>0.267<', false); // the default preset's target

        $this->assertFalse(Vehicle3DSetting::where('vehicle_id', $this->vehicle()->id)->exists());
    }

    public function test_the_preset_of_the_vehicle_decides_the_target(): void
    {
        $this->vehicle()->threeDSettings->update(['preset' => 'pickup']);
        $this->fakeAnalyzer();

        $this->check($this->makeModel())->assertOk()->assertSee('>0.318<', false)->assertSee('target length 5.6 studio units');
    }

    public function test_a_refused_framing_form_after_a_check_still_shows_its_message(): void
    {
        $model = $this->makeModel();

        // The browser sends the form from the check-size address.
        $this->asAdmin()->from(route('admin.models.check-size', [self::DBS, $model]))
            ->followingRedirects()
            ->put(route('admin.models.framing', self::DBS), ['preset' => 'coupe', 'scale' => '500'])
            ->assertOk()
            ->assertSee('The scale field must not be greater than 100.')
            ->assertSee('value="500"', false);
        $this->assertNull($this->vehicle()->threeDSettings->scale);
    }

    public function test_a_waiting_optimisation_does_not_reload_the_result_away(): void
    {
        $this->fakeAnalyzer();
        $model = $this->makeModel();
        Queue::fake();
        $this->asAdmin()->post(route('admin.models.optimize', [self::DBS, $model]), ['profile' => 'balanced', 'texture' => 2048, 'geometry' => 75, 'compression' => 'meshopt'])
            ->assertSessionHasNoErrors();

        $this->assertMatchesRegularExpression('/data-signature="[^"]*"\s+data-pending/', $this->asAdmin()->get(route('admin.models.show', self::DBS))->getContent());
        $this->assertDoesNotMatchRegularExpression('/data-signature="[^"]*"\s+data-pending/', $this->check($model)->assertOk()->getContent());
    }

    // ------------------------------------------------------------- end to end

    public function test_a_real_file_is_measured_by_the_real_script(): void
    {
        if (! is_dir(base_path('node_modules/@gltf-transform/core')) || ! Process::run([config('vehicle_3d.models.node_binary'), '--version'])->successful()) {
            $this->markTestSkipped('Node.js and the npm packages (npm install) are needed for the real glTF tools.');
        }
        $model = $this->makeModel(bytes: $this->boxGlb([['size' => [8, 4.75, 17.6]]]));
        $before = $this->everything();

        $this->check($model)->assertOk()->assertSee('Measured X 8 · Y 4.75 · Z 17.6')->assertSee('confidence high')->assertSee('>0.267<', false);

        $this->assertSame($before, $this->everything());
    }
}
