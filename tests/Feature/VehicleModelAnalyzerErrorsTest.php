<?php

namespace Tests\Feature;

use App\Services\Models\VehicleModelAnalyzer;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\ProcessResult;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyTimedOut;
use Symfony\Component\Process\Process as SymfonyProcess;
use Tests\Support\GlbFixtures;
use Tests\TestCase;

/**
 * VehicleModelAnalyzer when something goes wrong: files that are not usable
 * GLBs, and a measuring script that fails, hangs or prints nonsense. The
 * script is faked here (VehicleModelAnalyzerTest runs the real one), except
 * where Node.js itself is missing. analyze() must never throw.
 */
class VehicleModelAnalyzerErrorsTest extends TestCase
{
    use GlbFixtures;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = storage_path('framework/testing/analyzer-'.uniqid());
        File::ensureDirectoryExists($this->folder);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    private function write(?string $bytes = null): string
    {
        file_put_contents($this->folder.'/model.glb', $bytes ?? $this->boxGlb([['size' => [1, 1, 1]]]));
        clearstatcache(); // PHP remembers the size of the file written before

        return $this->folder.'/model.glb';
    }

    /** What analyze() returns when the script prints this and exits with this code. */
    private function analyzeWith(string $output, string $errorOutput = '', int $exitCode = 0): array
    {
        Process::fake(fn () => Process::result($output, $errorOutput, $exitCode));

        return app(VehicleModelAnalyzer::class)->analyze($this->write());
    }

    private function assertFails(string $message, array $result): void
    {
        $this->assertSame(['ok', 'error', 'report'], array_keys($result));
        $this->assertFalse($result['ok']);
        $this->assertNull($result['report']);
        $this->assertStringContainsString($message, $result['error']);
    }

    /** A complete report, as scripts/gltf/analyze.mjs prints it. */
    private function completeReport(): array
    {
        $vector = ['x' => 1, 'y' => 2.5, 'z' => 3];
        $bounds = ['min' => ['x' => 0, 'y' => -1, 'z' => 0], 'max' => $vector, 'dimensions' => ['x' => 1, 'y' => 3.5, 'z' => 3]];

        return [
            'ok' => true,
            'reportVersion' => 1,
            'file' => ['sizeBytes' => 1000, 'sha256' => str_repeat('a1', 32)],
            'units' => null,
            'orientation' => null,
            'scene' => ['name' => null, 'index' => 0, 'count' => 1],
            'bounds' => [...$bounds, 'center' => $vector],
            'longestAxis' => ['axis' => 'y', 'length' => 3.5, 'tiedWith' => ['z']],
            'lowestPoint' => ['y' => -1, 'position' => $vector, 'node' => 'Body'],
            'geometry' => ['nodes' => 1, 'sceneNodes' => 1, 'meshNodes' => 1, 'meshes' => 1, 'primitives' => 1, 'drawnVertices' => 8, 'drawnTriangles' => 12, 'unusedVertices' => 0],
            'rootNodes' => [['name' => 'Body', 'translation' => [0, 0, 0], 'rotation' => [0, 0, 0, 1], 'scale' => [1, 1, 1]]],
            'largestNodes' => [['name' => 'Body', 'vertices' => 8, 'triangles' => 12, ...$bounds]],
            'outliers' => [['node' => 'Stray', 'vertices' => 8, 'dimensions' => $vector, 'reductionPercentWithoutIt' => ['x' => 0, 'y' => 95.2, 'z' => 0]]],
            'features' => ['skinnedNodes' => 0, 'morphedPrimitives' => 0, 'animations' => 0, 'instancedNodes' => 0, 'instances' => 0, 'extensionsUsed' => ['KHR_materials_clearcoat']],
            'confidence' => 'low',
            'warnings' => [['level' => 'low', 'code' => 'outliers', 'message' => '1 small part.']],
            'durationMs' => 5,
        ];
    }

    // ----------------------------------------------------------------- files

    public function test_unusable_files_are_refused_before_node_starts(): void
    {
        Process::fake();
        $valid = $this->boxGlb([['size' => [1, 1, 1]]]);
        $external = $this->boxGlb([['size' => [1, 1, 1]]], function (array $gltf, string $bin) {
            $gltf['images'] = [['uri' => 'https://example.com/paint.png']];

            return [$gltf, $bin];
        });

        foreach ([
            'not a GLB file' => 'just some text that is long enough to be a header',
            'content does not start with' => '',
            'GLB version 1' => substr_replace($valid, pack('V', 1), 4, 4),
            'incomplete or damaged' => substr($valid, 0, -8),
            'first part is not the glTF JSON' => substr_replace($valid, 'XXXX', 16, 4),
            'description cannot be read' => substr_replace($valid, '!', 20, 1),
            'external files' => $external,
        ] as $message => $bytes) {
            $this->assertFails($message, app(VehicleModelAnalyzer::class)->analyze($this->write($bytes)));
        }
        $this->assertFails('cannot be read', app(VehicleModelAnalyzer::class)->analyze($this->folder.'/missing.glb'));
        $this->assertFails('cannot be read', app(VehicleModelAnalyzer::class)->analyze($this->folder));

        // An empty description is an error too, never an exception.
        $this->assertFails('', app(VehicleModelAnalyzer::class)->analyze($this->write('glTF'.pack('VV', 2, 20).pack('V', 0).'JSON')));

        Process::assertNothingRan();
    }

    // ---------------------------------------------------------------- script

    public function test_the_script_is_run_through_the_existing_node_setup(): void
    {
        config(['vehicle_3d.models.node_binary' => 'my-node', 'vehicle_3d.models.validation_timeout' => 123]);
        Process::fake(fn () => Process::result(json_encode($this->completeReport())));
        $path = $this->write();

        $result = app(VehicleModelAnalyzer::class)->analyze($path);

        $this->assertTrue($result['ok'], (string) $result['error']);
        $this->assertSame($this->completeReport(), $result['report']);
        Process::assertRanTimes(fn ($process) => $process->command === ['my-node', 'scripts/gltf/analyze.mjs', '--file', $path]
            && $process->timeout === 123 && $process->path === base_path(), 1);
    }

    public function test_text_before_the_report_is_ignored(): void
    {
        $this->assertTrue($this->analyzeWith("a note\r\n{\"ok\":false}\n".json_encode($this->completeReport())."\n\n")['ok']);
    }

    public function test_the_reason_the_script_gives_is_passed_on(): void
    {
        $this->assertFails('could not measure this file: The file contains no scene.', $this->analyzeWith('{"ok":false,"error":"The file contains no scene."}', '', 1));
        $this->assertFails('unknown error', $this->analyzeWith('{"ok":false,"error":["not","text"]}', '', 1));
    }

    public function test_a_crash_is_an_error_even_with_a_complete_report(): void
    {
        $this->assertFails('failed: Error: out of memory', $this->analyzeWith('', "node:internal\nError: out of memory\n", 134));
        $this->assertFails('failed: exit code 3', $this->analyzeWith('', '', 3));
        $this->assertFails('failed: exit code 1', $this->analyzeWith(json_encode($this->completeReport()), '', 1));
    }

    public function test_malformed_output_is_an_error(): void
    {
        foreach (['', 'not json', '{"ok":true', 'null', '42', '"text"', 'true', '[]', '{}', '{"ok":true}', '{"ok":"yes"}', "\xFF\xFE"] as $output) {
            $this->assertFails('did not produce a usable report', $this->analyzeWith($output));
        }
    }

    public function test_a_report_missing_any_documented_part_is_an_error(): void
    {
        $paths = [];
        $collect = function (array $part, string $prefix) use (&$collect, &$paths) {
            foreach ($part as $key => $value) {
                // An entry of a list is optional, but not a number of a list of numbers.
                if (! is_int($key)) {
                    $paths[] = $prefix.$key;
                }
                if (is_array($value)) {
                    $collect($value, $prefix.$key.'.');
                }
            }
        };
        $collect($this->completeReport(), '');
        $this->assertGreaterThan(90, count($paths));

        foreach ($paths as $path) {
            $report = $this->completeReport();
            Arr::forget($report, $path);
            $this->assertNotSame($this->completeReport(), $report, $path);

            $this->assertFalse($this->analyzeWith(json_encode($report))['ok'], "{$path} is missing, but the report was accepted");
        }
    }

    public function test_a_report_with_an_impossible_value_is_an_error(): void
    {
        foreach ([
            'reportVersion' => [2, '1', null],
            'units' => ['m', 1],                // never guessed
            'orientation' => ['+z', []],
            'file.sha256' => ['', str_repeat('g', 64), str_repeat('a', 64)."\n"],
            'file.sizeBytes' => [-1, '10', 1.5],
            'scene.name' => [5, []],
            'scene.index' => [-1],
            'bounds.min.x' => ['0', null, true, 99],         // 99: min above max
            'bounds.dimensions.y' => [-1],
            'bounds.center' => [[1, 2, 3], null],
            'longestAxis.axis' => ['w', 'X', null],
            'longestAxis.length' => [-1, '3'],
            'longestAxis.tiedWith' => ['z', ['w'], [1], ['a' => 'z']],
            'lowestPoint' => [null, 'Body'],
            'lowestPoint.node' => [null, 5],
            'geometry.drawnVertices' => [-1, 1.5, '8'],
            'rootNodes' => [null, ['x'], ['a' => []]],
            'rootNodes.0.rotation' => [[0, 0, 0], [0, 0, 0, '1']],
            'largestNodes' => ['none', [[]]],
            'outliers' => [null, [['node' => 'x']]],
            'features.extensionsUsed' => [null, [1]],
            'confidence' => ['certain', null, true],
            'warnings' => [null, ['text'], [['level' => 'fatal', 'code' => 'a', 'message' => 'b']]],
            'durationMs' => [null, -1],
        ] as $path => $values) {
            foreach ($values as $value) {
                $report = $this->completeReport();
                Arr::set($report, $path, $value);

                $this->assertFails('usable report', $this->analyzeWith(json_encode($report)));
            }
        }

        // A number too large for a float becomes infinity when it is read.
        $this->assertFails('usable report', $this->analyzeWith(str_replace('"length":3.5', '"length":1e999', json_encode($this->completeReport()))));
    }

    public function test_a_timeout_is_an_error(): void
    {
        config(['vehicle_3d.models.validation_timeout' => 7]);
        Process::fake(function () {
            $process = new SymfonyProcess(['node']);

            throw new ProcessTimedOutException(new SymfonyTimedOut($process, SymfonyTimedOut::TYPE_GENERAL), new ProcessResult($process));
        });

        $this->assertFails('did not finish within 7 seconds', app(VehicleModelAnalyzer::class)->analyze($this->write()));
    }

    public function test_any_other_exception_is_an_error_too(): void
    {
        Process::fake(fn () => throw new \RuntimeException('The process could not be started.'));

        $this->assertFails('could not be run: The process could not be started.', app(VehicleModelAnalyzer::class)->analyze($this->write()));
    }

    public function test_a_missing_node_js_is_an_error(): void
    {
        config(['vehicle_3d.models.node_binary' => 'no-such-node-binary-for-tests']); // really started, nothing faked

        $this->assertFails('The analysis', app(VehicleModelAnalyzer::class)->analyze($this->write()));
    }
}
