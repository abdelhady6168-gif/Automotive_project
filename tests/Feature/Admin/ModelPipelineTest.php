<?php

namespace Tests\Feature\Admin;

use App\Models\ModelOptimization;
use App\Models\User;
use App\Models\VehicleModel;
use App\Services\Models\ModelInspector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ModelTestHelpers;
use Tests\TestCase;

/**
 * The REAL glTF tools (scripts/gltf/inspect.mjs and optimize.mjs, run with
 * Node.js) together with the PHP workflow: validation, automatic Meshopt
 * optimisation and manual Draco optimisation of a small generated cube,
 * plus a read-only check of the Jesko file.
 *
 * Skipped when Node.js or the npm packages are not installed.
 */
class ModelPipelineTest extends TestCase
{
    use ModelTestHelpers;
    use RefreshDatabase;

    protected bool $seed = true;

    private const JESKO_FILE = 'models/jesko/koenigsegg-jesko-attack.glb';
    private const JESKO_SHA256 = '290bca8a08a540649325a9f1917272b1906fa65aaec325213c1421841ac95b7a';

    protected function setUp(): void
    {
        parent::setUp();

        if (! is_dir(base_path('node_modules/@gltf-transform/core')) || ! Process::run([config('vehicle_3d.models.node_binary'), '--version'])->successful()) {
            $this->markTestSkipped('Node.js and the npm packages (npm install) are needed for the real glTF tools.');
        }
        Storage::fake('uploads');
    }

    private function admin(): User
    {
        return User::where('email', config('admin.email'))->firstOrFail();
    }

    private function upload(string $bytes): VehicleModel
    {
        $this->actingAs($this->admin())
            ->post(route('admin.models.upload', 'aston-martin-db12'), ['model_file' => UploadedFile::fake()->createWithContent('cube.glb', $bytes)])
            ->assertSessionHasNoErrors();

        return VehicleModel::where('kind', VehicleModel::KIND_ORIGINAL)->latest('id')->firstOrFail();
    }

    public function test_the_real_validator_accepts_a_valid_model(): void
    {
        $model = $this->upload($this->glb());

        $this->assertSame(VehicleModel::STATUS_AWAITING_APPROVAL, $model->status, (string) $model->validation_error);
        $this->assertSame(0, $model->validator_errors);
        $this->assertSame(12, $model->triangle_count);
        $this->assertSame(1, $model->material_count);
        $this->assertSame('2.0', $model->gltf_version);
        $this->assertSame('2.0.0-dev.3.10', $model->validator_version);
    }

    public function test_the_real_validator_rejects_a_model_with_errors(): void
    {
        // Same length, but the position accessor now claims more data than its buffer holds.
        $broken = str_replace('"count":8,', '"count":9,', $this->glb());

        $model = $this->upload($broken);

        $this->assertSame(VehicleModel::STATUS_INVALID, $model->status);
        $this->assertGreaterThan(0, $model->validator_errors);
        $this->assertNotEmpty($model->validation_messages);
    }

    public function test_the_jesko_file_validates_and_is_left_untouched(): void
    {
        $result = app(ModelInspector::class)->inspect(public_path(self::JESKO_FILE));

        $this->assertTrue($result['valid'], (string) $result['error']);
        $this->assertSame(111, $result['attributes']['material_count']);
        $this->assertSame(515378, $result['attributes']['triangle_count']);
        $this->assertSame(self::JESKO_SHA256, hash_file('sha256', public_path(self::JESKO_FILE)));
    }

    public function test_automatic_meshopt_optimisation_end_to_end(): void
    {
        $this->setThresholdBytes(1024);
        $bytes = $this->glb(2048); // above the threshold: Balanced (Meshopt) runs at once (sync queue)

        $original = $this->upload($bytes);

        $run = ModelOptimization::sole();
        $this->assertSame('automatic', $run->trigger);
        $this->assertSame(ModelOptimization::STATUS_SUCCEEDED, $run->status, (string) $run->error);
        $copy = $run->resultModel;
        $this->assertSame(VehicleModel::STATUS_AWAITING_APPROVAL, $copy->status);
        $this->assertContains('EXT_meshopt_compression', $copy->requiredExtensions());
        $this->assertSame(0, $copy->validator_errors);
        $this->assertSame(12, $copy->triangle_count);
        $this->assertLessThan($original->size_bytes, $copy->size_bytes);
        $this->assertSame($bytes, Storage::disk('uploads')->get(substr($original->path, 8))); // original unchanged
        $this->assertSame([], glob(Storage::disk('uploads')->path('models/aston-martin-db12/optimized').'/*.partial'));
    }

    public function test_manual_draco_optimisation_keeps_the_materials(): void
    {
        $original = $this->upload($this->glb(materialName: 'Jesko_Paint'));

        $this->actingAs($this->admin())->post(route('admin.models.optimize', ['aston-martin-db12', $original]), [
            'profile' => 'custom', 'texture' => 4096, 'geometry' => 100, 'compression' => 'draco',
        ])->assertSessionHasNoErrors();

        $run = ModelOptimization::sole();
        $this->assertSame(ModelOptimization::STATUS_SUCCEEDED, $run->status, (string) $run->error);
        $copy = $run->resultModel;
        $this->assertContains('KHR_draco_mesh_compression', $copy->requiredExtensions());
        $this->assertSame(1, $copy->material_count);
        $this->assertStringContainsString('"Jesko_Paint"', Storage::disk('uploads')->get(substr($copy->path, 8))); // material names survive
    }

    public function test_simplification_and_no_compression_also_produce_valid_files(): void
    {
        $original = $this->upload($this->glb());

        $this->actingAs($this->admin())->post(route('admin.models.optimize', ['aston-martin-db12', $original]), [
            'profile' => 'performance', 'texture' => 1024, 'geometry' => 50, 'compression' => 'none',
        ]);

        $run = ModelOptimization::sole();
        $this->assertSame(ModelOptimization::STATUS_SUCCEEDED, $run->status, (string) $run->error);
        $this->assertSame([], $run->resultModel->requiredExtensions());
        $this->assertLessThanOrEqual(12, $run->triangles_after);
        $this->assertGreaterThan(0, $run->triangles_after);
    }
}
