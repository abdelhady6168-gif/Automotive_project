<?php

namespace App\Console\Commands;

use App\Services\Models\VehicleModelAnalyzer;
use Illuminate\Console\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Measures one GLB file and prints a summary and the complete JSON report:
 *
 *     php artisan models:analyze public/models/example.glb
 *
 * The path may be absolute, or relative to the current folder or the project.
 * Read-only: nothing is saved and the file is not changed.
 */
class AnalyzeModel extends Command
{
    protected $signature = 'models:analyze {path : The .glb file, e.g. public/models/example.glb}';

    protected $description = 'Measure a GLB model and print a report (read-only, nothing is saved)';

    public function handle(VehicleModelAnalyzer $analyzer): int
    {
        $path = (string) $this->argument('path');
        $absolute = realpath($path) ?: realpath(base_path($path));
        if ($absolute === false || ! is_file($absolute)) {
            $this->error('File not found: '.$this->safe($path));

            return self::FAILURE;
        }

        $result = $analyzer->analyze($absolute);
        if (! $result['ok']) {
            $this->error($this->safe($result['error']));

            return self::FAILURE;
        }

        $this->summary($absolute, $result['report']);
        $this->newLine();
        $this->line('Complete report (JSON):');
        $this->output->writeln(
            json_encode($result['report'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
            OutputInterface::OUTPUT_RAW,
        );

        return self::SUCCESS;
    }

    private function summary(string $file, array $report): void
    {
        $size = $report['bounds']['dimensions'];
        $longest = $report['longestAxis'];
        $tied = $longest['tiedWith'] === [] ? '' : ' (about the same as '.strtoupper(implode(', ', $longest['tiedWith'])).')';
        $geometry = $report['geometry'];

        $this->info('Model analysis (report only, nothing was changed)');
        $this->line('  File          '.$this->safe($file));
        $this->line("  Dimensions    X {$size['x']} · Y {$size['y']} · Z {$size['z']} (file units; real-world units unknown)");
        $this->line("  Centre        X {$report['bounds']['center']['x']} · Y {$report['bounds']['center']['y']} · Z {$report['bounds']['center']['z']} (relative to the file's origin)");
        $this->line('  Longest axis  '.strtoupper($longest['axis'])." {$longest['length']}{$tied} (does not show which end is the front)");
        $this->line("  Lowest point  y = {$report['lowestPoint']['y']} in \"".$this->safe($report['lowestPoint']['node']).'" (relative to the file\'s origin; may not be a tyre)');
        $this->line('                Drawn vertices only; the website may stand the model at a different level.');
        $this->line("  Geometry      {$geometry['nodes']} nodes · {$geometry['meshNodes']} mesh nodes · {$geometry['meshes']} meshes · ".number_format($geometry['drawnVertices']).' vertices · '.number_format($geometry['drawnTriangles']).' triangles');
        $this->line('  Confidence    '.$report['confidence']);

        foreach ($report['warnings'] as $warning) {
            $text = $this->safe($warning['message']);
            $warning['level'] === 'info' ? $this->line('  i '.$text) : $this->warn('  ! '.$text);
        }
        foreach ($report['outliers'] as $outlier) {
            $this->warn('    possible outlier: '.$this->safe($outlier['node']));
        }
    }

    /** Names come from the model file: no console tags and no control characters. */
    private function safe(string $text): string
    {
        $text = mb_scrub($text, 'UTF-8');

        return OutputFormatter::escape(preg_replace('/\p{C}+/u', ' ', $text));
    }
}
