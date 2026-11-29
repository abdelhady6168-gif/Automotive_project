<?php

namespace App\Services\Models;

use Closure;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Throwable;

/**
 * Measures a GLB file with scripts/gltf/analyze.mjs (Node.js): dimensions,
 * lowest point, longest axis, outliers and how far to trust the numbers.
 *
 * The numbers describe the drawn vertices of the file's default scene, in the
 * file's own units and relative to its own origin. They do not reproduce the
 * website's placement (centreOnGround uses Three.js' looser box); the script's
 * header lists the differences.
 *
 * REPORT ONLY. It reads the file and returns the report; it changes no file,
 * no database row and no setting, and nothing on the website uses it. It
 * never states real-world units or which way a vehicle faces.
 *
 * analyze() never throws: every problem comes back as an 'error' text, so a
 * caller can rely on the same three keys.
 */
class VehicleModelAnalyzer
{
    private const REPORT_VERSION = 1; // of scripts/gltf/analyze.mjs

    private const CONFIDENCE_LEVELS = ['high', 'medium', 'low'];

    private const WARNING_LEVELS = ['info', 'medium', 'low'];

    private const VECTOR = ['x', 'y', 'z'];

    public function __construct(
        private NodeScript $node,
        private ModelInspector $inspector,
    ) {}

    /**
     * @param  int|null  $timeoutSeconds  null: the model tools' usual validation timeout
     * @return array{ok: bool, error: ?string, report: ?array<string, mixed>}
     */
    public function analyze(string $absolutePath, ?int $timeoutSeconds = null): array
    {
        try {
            if ($problem = $this->inspector->quickCheck($absolutePath)) {
                return $this->failed($problem);
            }

            $timeout = $timeoutSeconds ?? (int) config('vehicle_3d.models.validation_timeout');
            $result = $this->node->run('analyze.mjs', ['--file', $absolutePath], $timeout);
            $report = $this->decode($result->output());

            if ($report !== null && ($report['ok'] ?? null) === false) {
                return $this->failed('The analysis tool could not measure this file: '.$this->text($report['error'] ?? null, 'unknown error'));
            }
            if (! $result->successful()) {
                return $this->failed('The analysis tool failed: '.$this->text(NodeScript::shortError($result), 'exit code '.$result->exitCode()));
            }
            if ($report === null || ! $this->isComplete($report)) {
                return $this->failed('The analysis tool did not produce a usable report.');
            }

            return ['ok' => true, 'error' => null, 'report' => $report];
        } catch (ProcessTimedOutException) {
            return $this->failed("The analysis did not finish within {$timeout} seconds.");
        } catch (Throwable $exception) {
            return $this->failed('The analysis could not be run: '.$this->text($exception->getMessage(), $exception::class));
        }
    }

    /** The script's report, or null if its last line is not a JSON object. */
    private function decode(string $output): ?array
    {
        try {
            return $this->inspector->lastJsonLine($output);
        } catch (\TypeError) {
            return null; // valid JSON but not an object or list, e.g. a bare number
        }
    }

    /**
     * Every documented part is there, with the right type: a report that is
     * only half there is never treated as a successful analysis.
     */
    private function isComplete(array $report): bool
    {
        return ($report['ok'] ?? null) === true
            && ($report['reportVersion'] ?? null) === self::REPORT_VERSION
            && $this->isFile($report['file'] ?? null)
            // Units and orientation must be stated, and stated as unknown.
            && array_key_exists('units', $report) && $report['units'] === null
            && array_key_exists('orientation', $report) && $report['orientation'] === null
            && $this->isScene($report['scene'] ?? null)
            && $this->isBounds($report['bounds'] ?? null)
            && $this->isVector($report['bounds']['center'] ?? null)
            && $this->isLongestAxis($report['longestAxis'] ?? null)
            && $this->isLowestPoint($report['lowestPoint'] ?? null)
            && $this->hasCounts($report['geometry'] ?? null, ['nodes', 'sceneNodes', 'meshNodes', 'meshes', 'primitives', 'drawnVertices', 'drawnTriangles', 'unusedVertices'])
            && $this->isListOf($report['rootNodes'] ?? null, fn (array $node) => is_string($node['name'] ?? null)
                && $this->isNumbers($node['translation'] ?? null, 3)
                && $this->isNumbers($node['rotation'] ?? null, 4)
                && $this->isNumbers($node['scale'] ?? null, 3))
            && $this->isListOf($report['largestNodes'] ?? null, fn (array $node) => is_string($node['name'] ?? null)
                && $this->hasCounts($node, ['vertices', 'triangles'])
                && $this->isBounds($node))
            && $this->isListOf($report['outliers'] ?? null, fn (array $outlier) => is_string($outlier['node'] ?? null)
                && $this->hasCounts($outlier, ['vertices'])
                && $this->isVector($outlier['dimensions'] ?? null)
                && $this->isVector($outlier['reductionPercentWithoutIt'] ?? null))
            && $this->hasCounts($report['features'] ?? null, ['skinnedNodes', 'morphedPrimitives', 'animations', 'instancedNodes', 'instances'])
            && $this->isListOfTexts($report['features']['extensionsUsed'] ?? null)
            && in_array($report['confidence'] ?? null, self::CONFIDENCE_LEVELS, true)
            && $this->isListOf($report['warnings'] ?? null, fn (array $warning) => in_array($warning['level'] ?? null, self::WARNING_LEVELS, true)
                && is_string($warning['code'] ?? null)
                && is_string($warning['message'] ?? null))
            && $this->hasCounts($report, ['durationMs']);
    }

    private function isFile(mixed $file): bool
    {
        return $this->hasCounts($file, ['sizeBytes'])
            && is_string($file['sha256'] ?? null)
            && preg_match('/^[0-9a-f]{64}$/D', $file['sha256']) === 1;
    }

    private function isScene(mixed $scene): bool
    {
        return $this->hasCounts($scene, ['index', 'count'])
            && array_key_exists('name', $scene)
            && ($scene['name'] === null || is_string($scene['name']));
    }

    /** min, max and dimensions, and no axis the wrong way round. */
    private function isBounds(mixed $bounds): bool
    {
        if (! is_array($bounds)) {
            return false;
        }
        foreach (['min', 'max', 'dimensions'] as $part) {
            if (! $this->isVector($bounds[$part] ?? null)) {
                return false;
            }
        }

        return collect(self::VECTOR)->every(
            fn (string $axis) => $bounds['max'][$axis] >= $bounds['min'][$axis] && $bounds['dimensions'][$axis] >= 0
        );
    }

    private function isLongestAxis(mixed $longest): bool
    {
        return is_array($longest)
            && in_array($longest['axis'] ?? null, self::VECTOR, true)
            && $this->isNumber($longest['length'] ?? null) && $longest['length'] >= 0
            && $this->isListOfTexts($longest['tiedWith'] ?? null)
            && array_diff($longest['tiedWith'], self::VECTOR) === [];
    }

    private function isLowestPoint(mixed $lowest): bool
    {
        return is_array($lowest)
            && $this->isNumber($lowest['y'] ?? null)
            && $this->isVector($lowest['position'] ?? null)
            && is_string($lowest['node'] ?? null);
    }

    private function isVector(mixed $vector): bool
    {
        return is_array($vector) && collect(self::VECTOR)->every(fn (string $axis) => $this->isNumber($vector[$axis] ?? null));
    }

    /** JSON such as 1e999 decodes to infinity, which is not a measurement. */
    private function isNumber(mixed $value): bool
    {
        return is_int($value) || (is_float($value) && is_finite($value));
    }

    private function isNumbers(mixed $list, int $length): bool
    {
        return is_array($list) && array_is_list($list) && count($list) === $length
            && collect($list)->every(fn ($value) => $this->isNumber($value));
    }

    /** Whole numbers from 0 under each of these keys. */
    private function hasCounts(mixed $values, array $keys): bool
    {
        return is_array($values)
            && collect($keys)->every(fn (string $key) => is_int($values[$key] ?? null) && $values[$key] >= 0);
    }

    private function isListOf(mixed $list, Closure $isValid): bool
    {
        return is_array($list) && array_is_list($list)
            && collect($list)->every(fn ($entry) => is_array($entry) && $isValid($entry));
    }

    private function isListOfTexts(mixed $list): bool
    {
        return is_array($list) && array_is_list($list) && collect($list)->every(fn ($entry) => is_string($entry));
    }

    private function text(mixed $message, string $default): string
    {
        return is_string($message) && trim($message) !== '' ? mb_substr(trim($message), 0, 300) : $default;
    }

    /** @return array{ok: false, error: string, report: null} */
    private function failed(string $error): array
    {
        return ['ok' => false, 'error' => $error, 'report' => null];
    }
}
