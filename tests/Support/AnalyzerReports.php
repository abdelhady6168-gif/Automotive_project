<?php

namespace Tests\Support;

/** A complete report, as scripts/gltf/analyze.mjs prints it, for a model of a given size. */
trait AnalyzerReports
{
    /**
     * @param  array{float, float, float}  $size  X, Y, Z
     * @param  array<string, 'info'|'medium'|'low'>  $warnings  code => level
     */
    protected function analyzerReport(array $size, array $warnings = [], string $sha256 = ''): array
    {
        $vector = fn (array $values) => array_combine(['x', 'y', 'z'], $values);
        $dimensions = $vector($size);
        $longest = max($size);
        $axis = array_search($longest, $dimensions, true);
        $tied = array_keys(array_filter($dimensions, fn ($length, $name) => $name !== $axis && $longest - $length <= $longest * 0.01, ARRAY_FILTER_USE_BOTH));
        $half = array_map(fn ($length) => $length / 2, $size);
        $bounds = ['min' => $vector(array_map(fn ($length) => -$length, $half)), 'max' => $vector($half), 'dimensions' => $dimensions];

        return [
            'ok' => true,
            'reportVersion' => 1,
            'file' => ['sizeBytes' => 2048, 'sha256' => $sha256 !== '' ? $sha256 : str_repeat('a', 64)],
            'units' => null,
            'orientation' => null,
            'scene' => ['name' => null, 'index' => 0, 'count' => 1],
            'bounds' => [...$bounds, 'center' => $vector([0, 0, 0])],
            'longestAxis' => ['axis' => $axis, 'length' => $longest, 'tiedWith' => $tied],
            'lowestPoint' => ['y' => -$half[1], 'position' => $bounds['min'], 'node' => 'Body'],
            'geometry' => ['nodes' => 1, 'sceneNodes' => 1, 'meshNodes' => 1, 'meshes' => 1, 'primitives' => 1, 'drawnVertices' => 8, 'drawnTriangles' => 12, 'unusedVertices' => 0],
            'rootNodes' => [['name' => 'Body', 'translation' => [0, 0, 0], 'rotation' => [0, 0, 0, 1], 'scale' => [1, 1, 1]]],
            'largestNodes' => [['name' => 'Body', 'vertices' => 8, 'triangles' => 12, ...$bounds]],
            'outliers' => [],
            'features' => ['skinnedNodes' => 0, 'morphedPrimitives' => 0, 'animations' => 0, 'instancedNodes' => 0, 'instances' => 0, 'extensionsUsed' => []],
            'confidence' => in_array('low', $warnings, true) ? 'low' : (in_array('medium', $warnings, true) ? 'medium' : 'high'),
            'warnings' => array_map(fn ($code, $level) => ['level' => $level, 'code' => $code, 'message' => "Note about {$code}."], array_keys($warnings), $warnings),
            'durationMs' => 5,
        ];
    }
}
