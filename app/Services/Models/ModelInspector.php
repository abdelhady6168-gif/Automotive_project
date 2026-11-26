<?php

namespace App\Services\Models;

/**
 * Checks GLB files. Two levels:
 *
 *   quickCheck()  PHP only, instant: is this really a GLB (binary glTF 2)?
 *                 Used on uploads before anything is stored, so the file's
 *                 CONTENT decides, not its name.
 *   inspect()     the full check, by scripts/gltf/inspect.mjs (Node.js):
 *                 the Khronos glTF validator plus a real parse with
 *                 glTF Transform (decoding Meshopt/Draco), with counts.
 *
 * A model is valid only if the report itself says so: no validator errors,
 * no external files, it parses, has a scene with triangles, and every
 * extension it REQUIRES can be displayed by the site's Three.js loader.
 * A script that merely "exits with 0" is never taken as proof.
 */
class ModelInspector
{
    public function __construct(private NodeScript $node) {}

    /** null if the file looks like a valid GLB 2 container, otherwise the reason. */
    public function quickCheck(string $absolutePath): ?string
    {
        if (! is_file($absolutePath) || ! is_readable($absolutePath)) {
            return 'The file cannot be read.';
        }
        $size = filesize($absolutePath);
        $handle = fopen($absolutePath, 'rb');
        $header = fread($handle, 20);

        try {
            if (strlen($header) < 20 || substr($header, 0, 4) !== 'glTF') {
                return 'This is not a GLB file (binary glTF): its content does not start with the GLB signature.';
            }
            $fields = unpack('Vversion/Vlength/VchunkLength/a4chunkType', substr($header, 4));
            if ($fields['version'] !== 2) {
                return "Only glTF 2.0 is supported (this file is GLB version {$fields['version']}).";
            }
            if ($fields['length'] !== $size) {
                return 'The file is incomplete or damaged: its header declares '.number_format($fields['length']).' bytes but it has '.number_format($size).'.';
            }
            if ($fields['chunkType'] !== 'JSON' || $fields['chunkLength'] > $size - 20) {
                return 'The file is damaged: its first part is not the glTF JSON description.';
            }
            $json = json_decode(fread($handle, $fields['chunkLength']), true);
            if (! is_array($json) || ! str_starts_with((string) ($json['asset']['version'] ?? ''), '2.')) {
                return 'The file is damaged: its glTF description cannot be read.';
            }
            foreach ([...($json['buffers'] ?? []), ...($json['images'] ?? [])] as $resource) {
                if (isset($resource['uri']) && ! str_starts_with($resource['uri'], 'data:')) {
                    return 'The model refers to external files ('.$resource['uri'].'). Only self-contained .glb files are accepted.';
                }
            }

            return null;
        } finally {
            fclose($handle);
        }
    }

    /**
     * The full validation. Returns the column values for vehicle_models
     * plus 'valid' and, if not valid, 'error' (a plain-language reason).
     *
     * @return array{valid: bool, error: ?string, attributes: array<string, mixed>}
     */
    public function inspect(string $absolutePath): array
    {
        if ($problem = $this->quickCheck($absolutePath)) {
            return $this->invalid($problem);
        }

        $result = $this->node->run('inspect.mjs', ['--file', $absolutePath], (int) config('vehicle_3d.models.validation_timeout'));

        $report = $this->lastJsonLine($result->output());
        if (! is_array($report) || ! ($report['ok'] ?? false)) {
            return $this->invalid('The validation tool could not check this file: '.($report['error'] ?? NodeScript::shortError($result) ?: 'no report was produced').'.');
        }

        $parsed = $report['parsed'] ?? null;
        $required = $parsed['extensionsRequired'] ?? [];
        $attributes = [
            'gltf_version' => $parsed['gltfVersion'] ?? null,
            'validator_version' => $report['validatorVersion'] ?? null,
            'validator_errors' => (int) ($report['validator']['errors'] ?? 0),
            'validator_warnings' => (int) ($report['validator']['warnings'] ?? 0),
            'scene_count' => (int) ($parsed['scenes'] ?? 0),
            'node_count' => (int) ($parsed['nodes'] ?? 0),
            'mesh_count' => (int) ($parsed['meshes'] ?? 0),
            'material_count' => (int) ($parsed['materials'] ?? 0),
            'texture_count' => (int) ($parsed['textures'] ?? 0),
            'max_texture_size' => (int) ($parsed['maxTextureSize'] ?? 0),
            'triangle_count' => (int) ($parsed['triangles'] ?? 0),
            'vertex_count' => (int) ($parsed['vertices'] ?? 0),
            'extensions_used' => implode(',', $parsed['extensionsUsed'] ?? []),
            'extensions_required' => implode(',', $required),
            'validation_messages' => $report['validator']['messages'] ?? [],
        ];

        $unsupported = array_values(array_diff($required, config('vehicle_3d.models.supported_extensions')));
        $error = match (true) {
            $parsed === null => 'The file could not be parsed: '.($report['parseError'] ?? 'unknown error').'.',
            ($report['externalResources'] ?? []) !== [] => 'The model refers to external files: '.implode(', ', $report['externalResources']).'.',
            $attributes['validator_errors'] > 0 => "The glTF validator found {$attributes['validator_errors']} error(s); see the messages below.",
            ! str_starts_with((string) $attributes['gltf_version'], '2.') => 'Only glTF 2.0 models are supported.',
            $attributes['scene_count'] === 0 || $attributes['triangle_count'] === 0 => 'The model contains no scene with visible geometry.',
            $unsupported !== [] => 'The model requires '.implode(', ', $unsupported).', which the website\'s 3D viewer cannot decode.',
            default => null,
        };

        return ['valid' => $error === null, 'error' => $error, 'attributes' => $attributes];
    }

    /** The scripts print exactly one JSON line; anything else is ignored. */
    public function lastJsonLine(string $output): ?array
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', $output))));

        return $lines === [] ? null : json_decode(end($lines), true);
    }

    private function invalid(string $error): array
    {
        return ['valid' => false, 'error' => $error, 'attributes' => []];
    }
}
