<?php

namespace Tests\Support;

/**
 * Small generated GLB files for the model analyzer tests: boxes with known
 * sizes, so every measured number can be checked exactly.
 *
 *   boxGlb()     boxes placed by nodes, with optional changes to the glTF JSON
 *   meshGlb()    one mesh made of exactly the given vertices
 *   packGlb()    glTF JSON + binary data -> the bytes of a .glb file
 */
trait GlbFixtures
{
    /**
     * A GLB whose default scene has one node per box.
     *
     * @param  list<array{size: array{float, float, float}, node?: array<string, mixed>}>  $boxes  full size of each box (centred on its own origin) and its glTF node properties
     * @param  \Closure|null  $change  fn (array $gltf, string $bin): array{array, string}, e.g. to add a skin
     */
    protected function boxGlb(array $boxes, ?\Closure $change = null): string
    {
        $bin = '';
        $gltf = [
            'asset' => ['version' => '2.0', 'generator' => 'phpunit'],
            'scene' => 0,
            'scenes' => [['name' => 'Main', 'nodes' => array_keys($boxes)]],
            'nodes' => [], 'meshes' => [], 'accessors' => [], 'bufferViews' => [],
        ];

        foreach ($boxes as $i => $box) {
            $node = $box['node'] ?? [];
            $half = array_map(fn ($length) => $length / 2, $box['size']);
            $positions = [];
            foreach ([[-1, -1, -1], [1, -1, -1], [1, 1, -1], [-1, 1, -1], [-1, -1, 1], [1, -1, 1], [1, 1, 1], [-1, 1, 1]] as $corner) {
                foreach ($corner as $axis => $sign) {
                    $positions[] = $sign * $half[$axis];
                }
            }
            $indices = [0, 2, 1, 0, 3, 2, 4, 5, 6, 4, 6, 7, 0, 1, 5, 0, 5, 4, 2, 3, 7, 2, 7, 6, 1, 2, 6, 1, 6, 5, 3, 0, 4, 3, 4, 7];

            $position = $this->addAccessor($gltf, $bin, pack('g*', ...$positions), 5126, 8, 'VEC3', ['min' => array_map(fn ($h) => -$h, $half), 'max' => $half]);
            $index = $this->addAccessor($gltf, $bin, pack('v*', ...$indices), 5123, 36, 'SCALAR');

            $gltf['meshes'][] = ['primitives' => [['attributes' => ['POSITION' => $position], 'indices' => $index]]];
            $gltf['nodes'][] = ['mesh' => $i, 'name' => "Box{$i}", ...$node];
        }
        if ($change) {
            [$gltf, $bin] = $change($gltf, $bin);
        }

        return $this->packGlb($gltf, $bin);
    }

    /**
     * A GLB with one mesh made of exactly these vertices.
     *
     * @param  list<array{float, float, float}>  $vertices
     * @param  list<int>|null  $indices  null: a mesh without indices
     * @param  array<string, mixed>  $primitive  e.g. ['mode' => 5]
     * @param  array<string, mixed>  $node
     */
    protected function meshGlb(array $vertices, ?array $indices, array $primitive = [], array $node = []): string
    {
        return $this->boxGlb([['size' => [1, 1, 1], 'node' => $node]], function (array $gltf, string $bin) use ($vertices, $indices, $primitive) {
            // glTF requires min and max; only finite values can be written as JSON.
            $finite = array_filter($vertices, fn (array $vertex) => array_filter($vertex, fn ($value) => ! is_finite($value)) === []);
            $limits = fn (callable $limit) => array_map(fn (int $axis) => $limit(array_column($finite, $axis)), [0, 1, 2]);
            $position = $this->addAccessor($gltf, $bin, pack('g*', ...array_merge(...$vertices)), 5126, count($vertices), 'VEC3', ['min' => $limits('min'), 'max' => $limits('max')]);
            $gltf['meshes'][0]['primitives'][0] = ['attributes' => ['POSITION' => $position], ...$primitive];
            if ($indices !== null) {
                $gltf['meshes'][0]['primitives'][0]['indices'] = $this->addAccessor($gltf, $bin, pack('v*', ...$indices), 5123, count($indices), 'SCALAR');
            }

            return [$gltf, $bin];
        });
    }

    /** Appends data to the binary part and returns the new accessor's index. */
    protected function addAccessor(array &$gltf, string &$bin, string $data, int $componentType, int $count, string $type, array $extra = []): int
    {
        $bin .= str_repeat("\0", (4 - strlen($bin) % 4) % 4);
        $gltf['bufferViews'][] = ['buffer' => 0, 'byteOffset' => strlen($bin), 'byteLength' => strlen($data)];
        $gltf['accessors'][] = ['bufferView' => count($gltf['bufferViews']) - 1, 'componentType' => $componentType, 'count' => $count, 'type' => $type, ...$extra];
        $bin .= $data;

        return count($gltf['accessors']) - 1;
    }

    protected function packGlb(array $gltf, string $bin): string
    {
        $bin .= str_repeat("\0", (4 - strlen($bin) % 4) % 4);
        $gltf['buffers'] = [['byteLength' => strlen($bin)]];
        $json = json_encode($gltf);
        $json .= str_repeat(' ', (4 - strlen($json) % 4) % 4);

        return 'glTF'.pack('VV', 2, 12 + 8 + strlen($json) + 8 + strlen($bin))
            .pack('V', strlen($json)).'JSON'.$json
            .pack('V', strlen($bin))."BIN\0".$bin;
    }
}
