<?php

namespace App\Jobs;

use App\Models\ModelOptimization;
use App\Services\Models\ModelLibrary;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Optimises one model in the background (Laravel queue, "database" driver).
 *
 * The web request only creates a "queued" row in model_optimizations and
 * puts this job in the jobs table, then returns immediately. A queue worker
 * (`composer run dev`, or `php artisan queue:work --timeout=1800`) picks the
 * job up and calls ModelLibrary::runOptimization(), which does the work and
 * records the result. Without a running worker the run simply stays
 * "queued"; nothing is lost.
 */
class OptimizeVehicleModel implements ShouldQueue
{
    use Queueable;

    /** Seconds before the worker stops the job (large models take a while). */
    public int $timeout = 1800;

    /** Never retried automatically; the administrator can start it again. */
    public int $tries = 1;

    public function __construct(public int $optimizationId) {}

    public function handle(ModelLibrary $library): void
    {
        $optimization = ModelOptimization::find($this->optimizationId);

        // Deleted meanwhile, or already handled: nothing to do.
        if ($optimization === null || $optimization->status !== ModelOptimization::STATUS_QUEUED) {
            return;
        }

        $library->runOptimization($optimization);
    }

    /** Called by Laravel if the job crashes or times out: record it as failed. */
    public function failed(?Throwable $exception): void
    {
        $optimization = ModelOptimization::find($this->optimizationId);
        if ($optimization && $optimization->isPending()) {
            app(ModelLibrary::class)->markFailed($optimization, 'The background job stopped: '.($exception?->getMessage() ?? 'unknown error'));
        }
    }
}
