<?php

namespace App\Services\Models;

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\Process;

/**
 * Runs one of the glTF scripts in scripts/gltf with Node.js.
 *
 * Used by ModelInspector (inspect.mjs) and ModelLibrary (optimize.mjs).
 * The arguments are passed as an array, so Laravel quotes every value
 * itself (file names with spaces are safe, nothing is interpreted by a shell).
 *
 * Windows note: Node.js cannot start without the SystemRoot environment
 * variable (it needs it for its random number generator). Some ways of
 * running PHP, such as `php artisan serve`, pass only a few environment
 * variables on to PHP, so SystemRoot (and the temp folder) are added here
 * when they are missing.
 */
class NodeScript
{
    /** @param list<string> $arguments */
    public function run(string $script, array $arguments, int $timeoutSeconds): ProcessResult
    {
        return Process::path(base_path())
            ->env($this->environment())
            ->timeout($timeoutSeconds)
            ->run([config('vehicle_3d.models.node_binary'), 'scripts/gltf/'.$script, ...$arguments]);
    }

    /** The first line of the tool's error output, for messages in the Admin Panel. */
    public static function shortError(ProcessResult $result): string
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', $result->errorOutput()))));
        $relevant = collect($lines)->first(fn ($line) => str_contains($line, 'Error') || str_contains($line, 'failed')) ?? ($lines[0] ?? '');

        return mb_substr($relevant, 0, 300);
    }

    /** @return array<string, string> */
    private function environment(): array
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return [];
        }

        $windows = getenv('SystemRoot') ?: getenv('windir') ?: 'C:\\Windows';
        $temp = getenv('TEMP') ?: sys_get_temp_dir();

        return ['SystemRoot' => $windows, 'TEMP' => $temp, 'TMP' => getenv('TMP') ?: $temp];
    }
}
