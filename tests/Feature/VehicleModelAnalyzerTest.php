<?php

namespace Tests\Feature;

use App\Services\Models\NodeScript;
use App\Services\Models\VehicleModelAnalyzer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\Support\GlbFixtures;
use Tests\TestCase;

/**
 * The REAL measuring script (scripts/gltf/analyze.mjs, run with Node.js) on
 * small generated GLB files whose exact sizes are known. The service's error
 * handling is in VehicleModelAnalyzerErrorsTest.
 *
 * Skipped when Node.js or the npm packages are not installed.
 */
class VehicleModelAnalyzerTest extends TestCase
{
    use GlbFixtures;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        if (! is_dir(base_path('node_modules/@gltf-transform/core')) || ! Process::run([config('vehicle_3d.models.node_binary'), '--version'])->successful()) {
            $this->markTestSkipped('Node.js and the npm packages (npm install) are needed for the real glTF tools.');
        }
        $this->folder = storage_path('framework/testing/analyzer-'.uniqid());
        File::ensureDirectoryExists($this->folder);
    }

    protected function tearDown(): void
    {
        if (isset($this->folder)) {
            File::deleteDirectory($this->folder);
        }
        parent::tearDown();
    }

    private function write(string $bytes, string $name = 'model.glb'): string
    {
        file_put_contents($this->folder.'/'.$name, $bytes);

        return $this->folder.'/'.$name;
    }

    /** The report of a file that must be measurable. */
    private function report(string $bytes): array
    {
        $result = app(VehicleModelAnalyzer::class)->analyze($this->write($bytes));
        $this->assertTrue($result['ok'], (string) $result['error']);
        $this->assertNull($result['error']);

        return $result['report'];
    }

    /** @param array{float, float, float} $expected */
    private function assertVector(array $expected, array $vector, float $delta = 1e-5): void
    {
        $this->assertEqualsWithDelta(array_combine(['x', 'y', 'z'], $expected), $vector, $delta);
    }

    private function codes(array $report): array
    {
        return array_column($report['warnings'], 'code');
    }

    /**
     * A 2 × 2 × 2 box skinned to two joints: joint 0 at x = 10, joint 1 at
     * y = 20. $weights holds the weights of its eight vertices.
     */
    private function skinnedBox(array $weights, array $joints, array $node = []): string
    {
        return $this->boxGlb([['size' => [2, 2, 2], 'node' => $node]], function (array $gltf, string $bin) use ($weights, $joints) {
            $attributes = &$gltf['meshes'][0]['primitives'][0]['attributes'];
            $attributes['JOINTS_0'] = $this->addAccessor($gltf, $bin, pack('C*', ...array_merge(...$joints)), 5121, 8, 'VEC4');
            $attributes['WEIGHTS_0'] = $this->addAccessor($gltf, $bin, pack('g*', ...array_merge(...$weights)), 5126, 8, 'VEC4');
            $gltf['nodes'][] = ['name' => 'Joint0', 'translation' => [10, 0, 0]];
            $gltf['nodes'][] = ['name' => 'Joint1', 'translation' => [0, 20, 0]];
            $gltf['nodes'][0]['skin'] = 0;
            $gltf['skins'] = [['joints' => [1, 2]]];
            array_push($gltf['scenes'][0]['nodes'], 1, 2);

            return [$gltf, $bin];
        });
    }

    // ------------------------------------------------------- simple geometry

    public function test_the_dimensions_centre_and_lowest_point_of_a_box(): void
    {
        $report = $this->report($this->boxGlb([['size' => [2, 1, 4.5], 'node' => ['name' => 'Body', 'translation' => [1, 2, 3]]]]));

        $this->assertVector([2, 1, 4.5], $report['bounds']['dimensions']);
        $this->assertVector([0, 1.5, 0.75], $report['bounds']['min']);
        $this->assertVector([2, 2.5, 5.25], $report['bounds']['max']);
        $this->assertVector([1, 2, 3], $report['bounds']['center']);
        $this->assertEqualsWithDelta(1.5, $report['lowestPoint']['y'], 1e-6); // relative to the file's origin
        $this->assertSame('Body', $report['lowestPoint']['node']);
    }

    // ----------------------------------------------------------------- skins

    public function test_a_skinned_vertex_without_weights_follows_its_first_joint_as_in_three_js(): void
    {
        // Vertex 0 (-1, -1, -1) has no weights and names joint 1 first.
        $report = $this->report($this->skinnedBox(
            weights: [[0, 0, 0, 0], ...array_fill(0, 7, [1, 0, 0, 0])],
            joints: [[1, 0, 0, 0], ...array_fill(0, 7, [0, 0, 0, 0])],
        ));

        $this->assertVector([-1, -1, -1], $report['bounds']['min']);
        $this->assertVector([11, 19, 1], $report['bounds']['max']); // y 19 = -1 + joint 1's 20
    }

    public function test_a_skin_ignores_its_own_node_and_blends_normalised_weights_without_lowering_confidence(): void
    {
        // Weights 2 and 2 (not normalised): half of joint 0 (10, 0, 0) and half of joint 1 (0, 20, 0).
        $report = $this->report($this->skinnedBox(
            weights: array_fill(0, 8, [2, 2, 0, 0]),
            joints: array_fill(0, 8, [0, 1, 0, 0]),
            node: ['translation' => [500, 500, 500]],
        ));

        $this->assertVector([5, 10, 0], $report['bounds']['center']);
        $this->assertVector([2, 2, 2], $report['bounds']['dimensions']);
        $this->assertSame(1, $report['features']['skinnedNodes']);
        $this->assertSame(['skins'], $this->codes($report));
        $this->assertSame('info', $report['warnings'][0]['level']);
        $this->assertSame('high', $report['confidence']);
    }

    public function test_a_drawn_vertex_that_names_a_missing_joint_is_an_error(): void
    {
        $result = app(VehicleModelAnalyzer::class)->analyze($this->write($this->skinnedBox(
            weights: array_fill(0, 8, [1, 0, 0, 0]),
            joints: [[7, 0, 0, 0], ...array_fill(0, 7, [0, 0, 0, 0])],
        )));

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('position cannot be calculated', $result['error']);
    }

    // ------------------------------------------------------------ transforms

    public function test_nested_transforms_are_combined(): void
    {
        $report = $this->report($this->boxGlb([['size' => [2, 2, 2], 'node' => ['translation' => [1, 0, 0]]]], function (array $gltf, string $bin) {
            $gltf['nodes'][] = ['name' => 'Parent', 'children' => [0], 'translation' => [10, 5, 0], 'scale' => [2, 1, 1]];
            $gltf['scenes'][0]['nodes'] = [1];

            return [$gltf, $bin];
        }));

        $this->assertVector([10, 4, -1], $report['bounds']['min']); // x: 10 + 2 × (1 − 1)
        $this->assertVector([14, 6, 1], $report['bounds']['max']);
        $this->assertSame(2, $report['geometry']['sceneNodes']);
        $this->assertSame(1, $report['geometry']['meshNodes']);
        $this->assertSame(['Parent'], array_column($report['rootNodes'], 'name'));
    }

    public function test_negative_and_non_uniform_scale(): void
    {
        $report = $this->report($this->boxGlb([['size' => [2, 2, 2], 'node' => ['translation' => [3, 0, 0], 'scale' => [-1, 2, 0.5]]]]));

        $this->assertVector([2, 4, 1], $report['bounds']['dimensions']);
        $this->assertVector([2, -2, -0.5], $report['bounds']['min']);
    }

    public function test_a_rotated_mesh_is_measured_by_its_vertices_not_by_its_rotated_box(): void
    {
        // A triangle turned 45° about Z. Turning its box instead would give a width of 2.12.
        $report = $this->report($this->meshGlb([[1, 0, 0], [-1, 0, 0], [0, 1, 0]], [0, 1, 2], node: ['rotation' => [0, 0, sin(M_PI / 8), cos(M_PI / 8)]]));

        $this->assertVector([M_SQRT2, M_SQRT2, 0], $report['bounds']['dimensions']);
        $this->assertEqualsWithDelta(-M_SQRT1_2, $report['lowestPoint']['y'], 1e-5);
        $this->assertContains('flat', $this->codes($report));
    }

    // ------------------------------------------------ which vertices count

    public function test_unused_vertices_are_not_measured_but_mentioned(): void
    {
        $report = $this->report($this->meshGlb([[0, 0, 0], [1, 0, 0], [0, 1, 1], [0, -50, 0]], [0, 1, 2]));

        $this->assertVector([1, 1, 1], $report['bounds']['dimensions']);
        $this->assertEquals(0, $report['lowestPoint']['y']);
        $this->assertSame(3, $report['geometry']['drawnVertices']);
        $this->assertSame(1, $report['geometry']['unusedVertices']);
        $this->assertSame(['unused_vertices'], $this->codes($report));
        $this->assertSame('medium', $report['confidence']);
    }

    public function test_an_invalid_vertex_that_is_never_drawn_does_not_reject_the_model(): void
    {
        $report = $this->report($this->meshGlb([[0, 0, 0], [1, 0, 0], [0, 1, 1], [NAN, NAN, INF]], [0, 1, 2]));

        $this->assertVector([1, 1, 1], $report['bounds']['dimensions']);
        $this->assertContains('invalid_unused_vertices', $this->codes($report));
        $this->assertSame('medium', $report['confidence']);
    }

    public function test_an_invalid_vertex_that_is_drawn_does_reject_it(): void
    {
        $result = app(VehicleModelAnalyzer::class)->analyze($this->write($this->meshGlb([[0, 0, 0], [1, 0, 0], [NAN, 1, 1]], [0, 1, 2])));

        $this->assertFalse($result['ok']);
        $this->assertNull($result['report']);
        $this->assertStringContainsString('position cannot be calculated', $result['error']);
    }

    public function test_indices_without_a_vertex_are_ignored_and_mentioned(): void
    {
        $report = $this->report($this->meshGlb([[0, 0, 0], [1, 0, 0], [0, 1, 1]], [0, 1, 2, 0, 1, 99]));

        $this->assertVector([1, 1, 1], $report['bounds']['dimensions']);
        $this->assertContains('missing_vertices', $this->codes($report));
    }

    public function test_triangle_strips_fans_and_meshes_without_indices_are_counted(): void
    {
        $square = [[0, 0, 0], [2, 0, 0], [0, 3, 1], [2, 3, 1]];

        foreach ([5, 6] as $mode) { // TRIANGLE_STRIP, TRIANGLE_FAN
            $report = $this->report($this->meshGlb($square, [0, 1, 2, 3], ['mode' => $mode]));
            $this->assertSame(2, $report['geometry']['drawnTriangles']);
            $this->assertVector([2, 3, 1], $report['bounds']['dimensions']);
        }

        $report = $this->report($this->meshGlb(array_slice($square, 0, 3), null));
        $this->assertSame(1, $report['geometry']['drawnTriangles']);
        $this->assertSame(3, $report['geometry']['drawnVertices']);
    }

    public function test_points_are_included_with_a_warning(): void
    {
        $report = $this->report($this->meshGlb([[0, 0, 0], [2, 3, 1]], null, ['mode' => 0]));

        $this->assertVector([2, 3, 1], $report['bounds']['dimensions']);
        $this->assertSame(0, $report['geometry']['drawnTriangles']);
        $this->assertSame(['points_or_lines'], $this->codes($report));
    }

    // ------------------------------------------- morphs, animations, instances

    public function test_morph_targets_use_the_default_weights(): void
    {
        $morphed = fn (array $mesh, array $node = []) => $this->boxGlb([['size' => [2, 2, 2], 'node' => $node]], function (array $gltf, string $bin) use ($mesh) {
            $deltas = $this->addAccessor($gltf, $bin, pack('g*', ...array_merge(...array_fill(0, 8, [0, 10, 0]))), 5126, 8, 'VEC3', ['min' => [0, 10, 0], 'max' => [0, 10, 0]]);
            $gltf['meshes'][0]['primitives'][0]['targets'] = [['POSITION' => $deltas]];
            $gltf['meshes'][0] += $mesh;

            return [$gltf, $bin];
        });

        // No weights: 0. The mesh's weights, unless the node has its own.
        foreach ([[[], [], 0], [['weights' => [0.5]], [], 5], [['weights' => [0.5]], ['weights' => [1]], 10]] as [$mesh, $node, $height]) {
            $report = $this->report($morphed($mesh, $node));

            $this->assertVector([0, $height, 0], $report['bounds']['center']);
            $this->assertSame(['morph_targets'], $this->codes($report));
            $this->assertSame('high', $report['confidence']);
        }
    }

    public function test_animations_are_not_played_and_do_not_lower_confidence(): void
    {
        $report = $this->report($this->boxGlb([['size' => [2, 2, 2]]], function (array $gltf, string $bin) {
            $times = $this->addAccessor($gltf, $bin, pack('g*', 0, 1), 5126, 2, 'SCALAR', ['min' => [0], 'max' => [1]]);
            $moves = $this->addAccessor($gltf, $bin, pack('g*', 0, 90, 0, 0, 99, 0), 5126, 2, 'VEC3');
            $gltf['animations'] = [['samplers' => [['input' => $times, 'output' => $moves]], 'channels' => [['sampler' => 0, 'target' => ['node' => 0, 'path' => 'translation']]]]];

            return [$gltf, $bin];
        }));

        $this->assertVector([0, 0, 0], $report['bounds']['center']);
        $this->assertSame(1, $report['features']['animations']);
        $this->assertSame(['animations'], $this->codes($report));
        $this->assertSame('high', $report['confidence']);
    }

    /** A 2 × 2 × 2 box drawn three times: in place, at x = 10 (three times as wide) and at z = -20. */
    private function instancedBox(?\Closure $change = null): string
    {
        return $this->boxGlb([['size' => [2, 2, 2], 'node' => ['translation' => [0, 1, 0]]]], function (array $gltf, string $bin) use ($change) {
            $translations = $this->addAccessor($gltf, $bin, pack('g*', 0, 0, 0, 10, 0, 0, 0, 0, -20), 5126, 3, 'VEC3');
            $scales = $this->addAccessor($gltf, $bin, pack('g*', 1, 1, 1, 3, 1, 1, 1, 1, 1), 5126, 3, 'VEC3');
            $gltf['nodes'][0]['extensions']['EXT_mesh_gpu_instancing'] = ['attributes' => ['TRANSLATION' => $translations, 'SCALE' => $scales]];
            $gltf['extensionsUsed'] = ['EXT_mesh_gpu_instancing'];

            return $change ? $change($gltf, $bin) : [$gltf, $bin];
        });
    }

    public function test_every_gpu_instance_is_measured(): void
    {
        $report = $this->report($this->instancedBox());

        $this->assertVector([-1, 0, -21], $report['bounds']['min']);
        $this->assertVector([13, 2, 1], $report['bounds']['max']); // x: 10 + 3 × 1
        $this->assertSame(1, $report['features']['instancedNodes']);
        $this->assertSame(3, $report['features']['instances']);
        $this->assertSame(36, $report['geometry']['drawnTriangles']);
        $this->assertSame(24, $report['geometry']['drawnVertices']);
        $this->assertSame(['gpu_instancing'], $this->codes($report));
        $this->assertSame('high', $report['confidence']);
    }

    public function test_a_skin_with_instances_is_reported_as_not_fully_measured(): void
    {
        $report = $this->report($this->instancedBox(function (array $gltf, string $bin) {
            $attributes = &$gltf['meshes'][0]['primitives'][0]['attributes'];
            $attributes['JOINTS_0'] = $this->addAccessor($gltf, $bin, str_repeat("\0", 32), 5121, 8, 'VEC4');
            $attributes['WEIGHTS_0'] = $this->addAccessor($gltf, $bin, pack('g*', ...array_merge(...array_fill(0, 8, [1, 0, 0, 0]))), 5126, 8, 'VEC4');
            $gltf['nodes'][] = ['name' => 'Joint'];
            $gltf['nodes'][0]['skin'] = 0;
            $gltf['skins'] = [['joints' => [1]]];
            $gltf['scenes'][0]['nodes'][] = 1;

            return [$gltf, $bin];
        }));

        $this->assertContains('skinned_instancing', $this->codes($report));
        $this->assertSame('low', $report['confidence']);
    }

    // ---------------------------------------------- longest axis, outliers

    public function test_the_longest_axis_and_its_ties(): void
    {
        foreach ([
            [[2, 1, 4.5], 'z', []],
            [[4, 1, 4], 'x', ['z']],
            [[4.47, 1, 4.5], 'z', ['x']], // within 1 %
            [[4.4, 1, 4.5], 'z', []],
            [[3, 3, 3], 'x', ['y', 'z']],
        ] as [$size, $axis, $ties]) {
            $report = $this->report($this->boxGlb([['size' => $size]]));

            $this->assertSame($axis, $report['longestAxis']['axis']);
            $this->assertEqualsWithDelta(max($size), $report['longestAxis']['length'], 1e-6);
            $this->assertSame($ties, $report['longestAxis']['tiedWith']);
        }
    }

    public function test_a_small_part_that_stretches_the_model_is_a_possible_outlier(): void
    {
        $body = array_fill(0, 10, ['size' => [2, 1, 4]]);

        $report = $this->report($this->boxGlb([...$body, ['size' => [1, 1, 1], 'node' => ['name' => 'Stray', 'translation' => [0, -20, 0]]]]));

        $this->assertSame(['Stray'], array_column($report['outliers'], 'node'));
        $this->assertSame(8, $report['outliers'][0]['vertices']);
        $this->assertEqualsWithDelta(95.2, $report['outliers'][0]['reductionPercentWithoutIt']['y'], 0.1); // 21 -> 1
        $this->assertSame(['outliers'], $this->codes($report));
        $this->assertSame('low', $report['confidence']);
        $this->assertSame('Stray', $report['lowestPoint']['node']);

        $plain = $this->report($this->boxGlb($body));
        $this->assertSame([], $plain['outliers']);
        $this->assertSame([], $plain['warnings']);
        $this->assertSame('high', $plain['confidence']);
    }

    // ---------------------------------------------------------------- scenes

    public function test_only_the_default_scene_is_measured(): void
    {
        $twoScenes = fn (?int $default) => $this->boxGlb([['size' => [1, 1, 1]], ['size' => [5, 6, 7]]], function (array $gltf, string $bin) use ($default) {
            $gltf['scenes'] = [['name' => 'First', 'nodes' => [0]], ['name' => 'Second', 'nodes' => [1]]];
            unset($gltf['scene']);
            if ($default !== null) {
                $gltf['scene'] = $default;
            }

            return [$gltf, $bin];
        });

        foreach ([[1, 'Second', [5, 6, 7]], [0, 'First', [1, 1, 1]], [null, 'First', [1, 1, 1]]] as [$default, $name, $size]) {
            $report = $this->report($twoScenes($default));

            $this->assertSame($name, $report['scene']['name']);
            $this->assertSame(2, $report['scene']['count']);
            $this->assertVector($size, $report['bounds']['dimensions']);
            $this->assertSame(['multiple_scenes'], $this->codes($report));
        }
    }

    public function test_a_file_without_a_scene_or_visible_geometry_is_an_error(): void
    {
        foreach ([
            'no scene' => function (array $gltf, string $bin) {
                unset($gltf['scene'], $gltf['scenes']);

                return [$gltf, $bin];
            },
            'no visible geometry' => function (array $gltf, string $bin) {
                $gltf['nodes'] = [['name' => 'Empty']];

                return [$gltf, $bin];
            },
        ] as $expected => $change) {
            $result = app(VehicleModelAnalyzer::class)->analyze($this->write($this->boxGlb([['size' => [1, 1, 1]]], $change)));

            $this->assertFalse($result['ok']);
            $this->assertStringContainsString($expected, $result['error']);
        }
    }

    // ----------------------------------------------------------- compression

    public function test_draco_and_meshopt_models_are_measured(): void
    {
        $original = $this->write($this->boxGlb([['size' => [2, 1, 4.5], 'node' => ['translation' => [1, 2, 3]]]]), 'original.glb');

        foreach (['draco' => 'KHR_draco_mesh_compression', 'meshopt' => 'EXT_meshopt_compression'] as $compression => $extension) {
            $copy = $this->folder."/{$compression}.glb";
            $result = app(NodeScript::class)->run('optimize.mjs', ['--input', $original, '--output', $copy, '--texture', '2048', '--geometry', '100', '--compression', $compression], 120);
            $this->assertTrue($result->successful(), $result->output().$result->errorOutput());

            $report = $this->report(file_get_contents($copy));

            $this->assertContains($extension, $report['features']['extensionsUsed']);
            $this->assertVector([2, 1, 4.5], $report['bounds']['dimensions'], 0.001);
            $this->assertVector([1, 2, 3], $report['bounds']['center'], 0.001);
        }
    }

    // ----------------------------------------------------------- report only

    public function test_units_and_orientation_stay_unknown(): void
    {
        $report = $this->report($this->boxGlb([['size' => [2, 1, 4.5]]]));

        $this->assertArrayHasKey('units', $report);
        $this->assertNull($report['units']);
        $this->assertArrayHasKey('orientation', $report);
        $this->assertNull($report['orientation']);
    }

    public function test_the_analysis_changes_neither_the_file_nor_the_database(): void
    {
        $path = $this->write($this->boxGlb([['size' => [2, 1, 4.5]]]));
        touch($path, $modified = time() - 5000);
        $hash = hash_file('sha256', $path);
        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });

        $result = app(VehicleModelAnalyzer::class)->analyze($path);

        $this->assertTrue($result['ok'], (string) $result['error']);
        $this->assertSame($hash, $result['report']['file']['sha256']);
        $this->assertSame($hash, hash_file('sha256', $path));
        clearstatcache();
        $this->assertSame($modified, filemtime($path));
        $this->assertSame(['model.glb'], array_values(array_diff(scandir($this->folder), ['.', '..']))); // nothing written next to it
        $this->assertSame(0, $queries);
    }
}
