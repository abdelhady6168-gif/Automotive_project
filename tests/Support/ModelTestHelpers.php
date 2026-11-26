<?php

namespace Tests\Support;

use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * Helpers for the 3D model tests (Stage 7D).
 *
 *   glb()               the bytes of a small, valid GLB (a coloured cube),
 *                       optionally padded to an exact size in bytes
 *   fakeModelTools()    replaces the Node.js scripts (scripts/gltf) with
 *                       fakes, so the PHP workflow is tested quickly and
 *                       without Node; the real scripts have their own tests
 *                       (ModelPipelineTest)
 *   useTemporaryPublic() points public_path() at an empty temporary folder,
 *                       so "Register existing model" tests never touch the
 *                       project's real public/models (the Jesko)
 */
trait ModelTestHelpers
{
    private ?string $temporaryPublic = null;

    /** The commands the fake tools received (fakeModelTools). */
    protected array $toolCalls = [];

    /** Removes the temporary public folder after each test. */
    protected function tearDownModelTestHelpers(): void
    {
        if ($this->temporaryPublic !== null) {
            File::deleteDirectory($this->temporaryPublic);
            $this->temporaryPublic = null;
        }
    }

    /**
     * A valid binary glTF 2.0 file: one cube (8 vertices, 12 triangles) with
     * one material. With $size the JSON part is padded with spaces (still
     * valid JSON) so that the whole file is exactly $size bytes.
     */
    protected function glb(?int $size = null, string $materialName = 'Paint'): string
    {
        $positions = [-1, -1, -1, 1, -1, -1, 1, 1, -1, -1, 1, -1, -1, -1, 1, 1, -1, 1, 1, 1, 1, -1, 1, 1];
        $indices = [0, 2, 1, 0, 3, 2, 4, 5, 6, 4, 6, 7, 0, 1, 5, 0, 5, 4, 2, 3, 7, 2, 7, 6, 1, 2, 6, 1, 6, 5, 3, 0, 4, 3, 4, 7];
        $bin = pack('g*', ...$positions).pack('v*', ...$indices); // 96 + 72 = 168 bytes

        $json = json_encode([
            'asset' => ['version' => '2.0', 'generator' => 'phpunit'],
            'scene' => 0,
            'scenes' => [['nodes' => [0]]],
            'nodes' => [['mesh' => 0, 'name' => 'Cube']],
            'meshes' => [['primitives' => [['attributes' => ['POSITION' => 0], 'indices' => 1, 'material' => 0, 'mode' => 4]]]],
            'materials' => [['name' => $materialName, 'pbrMetallicRoughness' => ['baseColorFactor' => [0.8, 0.1, 0.1, 1], 'metallicFactor' => 0.5, 'roughnessFactor' => 0.4]]],
            'accessors' => [
                ['bufferView' => 0, 'componentType' => 5126, 'count' => 8, 'type' => 'VEC3', 'min' => [-1, -1, -1], 'max' => [1, 1, 1]],
                ['bufferView' => 1, 'componentType' => 5123, 'count' => 36, 'type' => 'SCALAR'],
            ],
            'bufferViews' => [
                ['buffer' => 0, 'byteOffset' => 0, 'byteLength' => 96, 'target' => 34962],
                ['buffer' => 0, 'byteOffset' => 96, 'byteLength' => 72, 'target' => 34963],
            ],
            'buffers' => [['byteLength' => strlen($bin)]],
        ]);

        $jsonLength = strlen($json) + (4 - strlen($json) % 4) % 4;
        if ($size !== null) {
            $this->assertSame(0, $size % 4, 'a GLB size is always a multiple of 4');
            $jsonLength = $size - 12 - 8 - 8 - strlen($bin);
            $this->assertGreaterThanOrEqual(strlen($json), $jsonLength, 'the requested size is too small for the cube');
        }
        $json = str_pad($json, $jsonLength, ' ');
        $total = 12 + 8 + strlen($json) + 8 + strlen($bin);

        return 'glTF'.pack('VV', 2, $total)
            .pack('V', strlen($json)).'JSON'.$json
            .pack('V', strlen($bin))."BIN\0".$bin;
    }

    /** What scripts/gltf/inspect.mjs reports for a valid model, with changes. */
    protected function inspectReport(array $parsed = [], array $report = []): array
    {
        return array_replace_recursive([
            'ok' => true,
            'validatorVersion' => '2.0.0-dev.3.10',
            'validator' => ['errors' => 0, 'warnings' => 0, 'infos' => 0, 'messages' => []],
            'externalResources' => [],
            'parsed' => [
                'gltfVersion' => '2.0', 'scenes' => 1, 'nodes' => 1, 'meshes' => 1, 'primitives' => 1,
                'materials' => 1, 'textures' => 0, 'maxTextureSize' => 0, 'textureMimeTypes' => [],
                'triangles' => 12, 'vertices' => 8, 'extensionsUsed' => [], 'extensionsRequired' => [],
            ],
            'parseError' => null,
        ], ['parsed' => $parsed], $report);
    }

    /**
     * Fakes the two Node.js scripts.
     *   $inspect   a report, or fn (string $file) => report, for inspect.mjs
     *   $optimize  null = success (the input is copied to the output, smaller
     *              by $shrinkTo bytes), or fn (array $arguments) => report
     * Every command is recorded in $this->toolCalls.
     */
    protected function fakeModelTools(array|\Closure|null $inspect = null, ?\Closure $optimize = null, ?int $shrinkTo = null): void
    {
        $this->toolCalls = [];

        Process::fake(function (PendingProcess $process) use ($inspect, $optimize, $shrinkTo) {
            $command = (array) $process->command;
            $this->toolCalls[] = $command;
            $argument = fn (string $name) => $command[array_search($name, $command, true) + 1] ?? null;

            if (in_array('scripts/gltf/inspect.mjs', $command, true)) {
                $report = $inspect instanceof \Closure ? $inspect($argument('--file')) : ($inspect ?? $this->inspectReport());

                return Process::result(json_encode($report));
            }

            if (in_array('scripts/gltf/optimize.mjs', $command, true)) {
                if ($optimize) {
                    return Process::result(json_encode($optimize($command, $argument)));
                }
                $bytes = $shrinkTo ? $this->glb($shrinkTo) : file_get_contents($argument('--input'));
                file_put_contents($argument('--output'), $bytes);

                return Process::result(json_encode([
                    'ok' => true, 'steps' => ['dedup', 'prune', $argument('--compression')], 'texturesResized' => 2,
                    'trianglesBefore' => 12, 'trianglesAfter' => 12, 'sizeBefore' => 0, 'sizeAfter' => strlen($bytes), 'durationMs' => 5,
                ]));
            }

            return Process::result('', 'unexpected command', 1);
        });
    }

    /** public_path() becomes an empty temporary folder with a models/ subfolder. */
    protected function useTemporaryPublic(): string
    {
        $this->temporaryPublic = storage_path('framework/testing/public-'.uniqid());
        File::ensureDirectoryExists($this->temporaryPublic.'/models');
        $this->app->usePublicPath($this->temporaryPublic);
        config(['vehicle_3d.models.registered_root' => $this->temporaryPublic.'/models']);

        return $this->temporaryPublic;
    }

    /** Writes a file into the temporary public folder and returns its public path. */
    protected function putPublicModel(string $path, string $bytes): string
    {
        File::ensureDirectoryExists(dirname($this->temporaryPublic.'/'.$path));
        file_put_contents($this->temporaryPublic.'/'.$path, $bytes);

        return $path;
    }

    /** The threshold, set so that it is exactly $bytes bytes. */
    protected function setThresholdBytes(int $bytes): void
    {
        config(['vehicle_3d.models.optimization_threshold_mb' => $bytes / 1048576]);
    }
}
