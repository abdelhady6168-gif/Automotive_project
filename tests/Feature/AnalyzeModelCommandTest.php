<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Console\Exception\RuntimeException;
use Tests\Support\GlbFixtures;
use Tests\TestCase;

/**
 * php artisan models:analyze {path} (App\Console\Commands\AnalyzeModel), with
 * the real measuring script. Skipped when Node.js or the npm packages are not
 * installed.
 */
class AnalyzeModelCommandTest extends TestCase
{
    use GlbFixtures;

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        if (! is_dir(base_path('node_modules/@gltf-transform/core')) || ! Process::run([config('vehicle_3d.models.node_binary'), '--version'])->successful()) {
            $this->markTestSkipped('Node.js and the npm packages (npm install) are needed for the real glTF tools.');
        }
        $this->folder = 'storage/framework/testing/analyzer-'.uniqid(); // relative to the project
        File::ensureDirectoryExists(base_path($this->folder));
    }

    protected function tearDown(): void
    {
        if (isset($this->folder)) {
            File::deleteDirectory(base_path($this->folder));
        }
        parent::tearDown();
    }

    private function write(string $bytes): string
    {
        file_put_contents(base_path($this->folder.'/model.glb'), $bytes);

        return $this->folder.'/model.glb';
    }

    /** @return array{int, string} exit code and output */
    private function analyze(string $path): array
    {
        return [Artisan::call('models:analyze', ['path' => $path]), Artisan::output()];
    }

    /** The JSON printed after the summary. */
    private function jsonPart(string $output): array
    {
        $this->assertStringContainsString('Complete report (JSON):', $output);

        return json_decode(explode('Complete report (JSON):', $output, 2)[1], true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_the_summary_and_the_complete_report_are_printed(): void
    {
        $path = $this->write($this->boxGlb([['size' => [2, 1, 4.5], 'node' => ['name' => 'Body', 'translation' => [0, 3, 0]]]]));

        [$code, $output] = $this->analyze($path);

        $this->assertSame(0, $code, $output);
        foreach ([
            'report only, nothing was changed',
            'Dimensions    X 2 · Y 1 · Z 4.5 (file units; real-world units unknown)',
            "Centre        X 0 · Y 3 · Z 0 (relative to the file's origin)",
            'Longest axis  Z 4.5 (does not show which end is the front)',
            'Lowest point  y = 2.5 in "Body"',
            'the website may stand the model at a different level',
            'Geometry      1 nodes · 1 mesh nodes · 1 meshes · 8 vertices · 12 triangles',
            'Confidence    high',
        ] as $line) {
            $this->assertStringContainsString($line, $output);
        }

        $report = $this->jsonPart($output);
        $this->assertTrue($report['ok']);
        $this->assertNull($report['units']);
        $this->assertNull($report['orientation']);
        $this->assertSame(hash_file('sha256', base_path($path)), $report['file']['sha256']);
    }

    public function test_absolute_paths_and_paths_with_spaces_work(): void
    {
        $path = base_path($this->folder.'/a model (1) & co.glb');
        file_put_contents($path, $this->boxGlb([['size' => [1, 2, 3]]]));

        [$code, $output] = $this->analyze($path);

        $this->assertSame(0, $code, $output);
        $this->assertSame(3, $this->jsonPart($output)['bounds']['dimensions']['z']);
    }

    public function test_warnings_ties_and_possible_outliers_are_shown(): void
    {
        $body = array_fill(0, 10, ['size' => [4, 1, 4]]);

        [$code, $output] = $this->analyze($this->write($this->boxGlb([...$body, ['size' => [1, 1, 1], 'node' => ['name' => 'Stray', 'translation' => [0, -2, 0]]]])));

        $this->assertSame(0, $code, $output); // a warning is not a failure
        $this->assertStringContainsString('Longest axis  X 4 (about the same as Z)', $output);
        $this->assertStringContainsString('Confidence    low', $output);
        $this->assertStringContainsString('! 1 small part(s) stretch the overall size', $output);
        $this->assertStringContainsString('possible outlier: Stray', $output);
    }

    public function test_a_missing_file_or_folder_fails(): void
    {
        foreach ([$this->folder.'/missing.glb', $this->folder] as $path) {
            [$code, $output] = $this->analyze($path);

            $this->assertSame(1, $code);
            $this->assertStringContainsString('File not found: '.$path, $output);
            $this->assertStringNotContainsString('JSON', $output);
        }
    }

    public function test_the_path_is_required(): void
    {
        $this->expectException(RuntimeException::class);

        Artisan::call('models:analyze');
    }

    public function test_a_file_that_is_not_a_model_fails_with_the_reason(): void
    {
        [$code, $output] = $this->analyze($this->write('this is certainly not a model file'));

        $this->assertSame(1, $code);
        $this->assertStringContainsString('This is not a GLB file', $output);
        $this->assertStringNotContainsString('JSON):', $output);
    }

    public function test_names_in_the_model_cannot_control_the_terminal(): void
    {
        $name = "<error>red</error> <href=https://example.com>link</>\e[31m\e]0;title\x07\r\nFake line\u{202E}\u{9B}31m";

        [$code, $output] = $this->analyze($this->write($this->boxGlb([['size' => [1, 1, 1], 'node' => ['name' => $name]]])));

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('<error>red</error> <href=https://example.com>link</>', $output); // shown as text
        foreach (["\e", "\x07", "\u{202E}", "\u{9B}"] as $control) {
            $this->assertStringNotContainsString($control, $output);
        }
        $this->assertDoesNotMatchRegularExpression('/^Fake line/m', $output);
        $this->assertSame($name, $this->jsonPart($output)['lowestPoint']['node']); // complete and exact in the JSON
    }

    public function test_nothing_is_changed(): void
    {
        $path = $this->write($this->boxGlb([['size' => [2, 1, 4.5]]]));
        $hash = hash_file('sha256', base_path($path));
        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });

        [$code] = $this->analyze($path);

        $this->assertSame(0, $code);
        $this->assertSame($hash, hash_file('sha256', base_path($path)));
        $this->assertSame(['model.glb'], array_values(array_diff(scandir(base_path($this->folder)), ['.', '..'])));
        $this->assertSame(0, $queries);
    }
}
