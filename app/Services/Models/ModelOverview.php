<?php

namespace App\Services\Models;

use App\Models\ModelOptimization;
use App\Models\Vehicle;
use App\Models\VehicleModel;
use App\Services\Vehicle3DService;
use Illuminate\Support\Collection;

/**
 * Describes a vehicle's 3D model state in plain words for the Admin Panel:
 * one of five statuses, what the website shows, and the next step.
 * It only READS; every change still goes through ModelLibrary.
 *
 *   Processing   an optimisation is queued or running
 *   Published    the website shows a model published in the Admin Panel
 *   Needs review a valid model waits for preview/approval or publishing
 *   Failed       the newest model failed validation, or its last optimisation failed
 *   Not added    no usable model yet (for the Jesko: its existing public file is used)
 *
 * The workflow steps: 1 Add model · 2 Validate · 3 Preview & approve · 4 Publish.
 */
class ModelOverview
{
    /** After this long in the queue, the page warns that no worker seems to be running. */
    public const IDLE_WORKER_SECONDS = 60;

    public function __construct(private Vehicle3DService $vehicle3D) {}

    /**
     * @param  Collection<int, VehicleModel>  $models  the vehicle's models (newest first), with optimizations loaded
     * @return array{status: string, tone: string, next: string, step: int, website: string, websiteTone: string,
     *               pending: ?ModelOptimization, idleWorker: bool, nextModel: ?VehicleModel}
     */
    public function describe(Vehicle $vehicle, Collection $models): array
    {
        $runs = $models->flatMap->optimizations->sortByDesc('id')->values();
        $pending = $runs->first(fn (ModelOptimization $run) => $run->isPending());
        $live = $this->vehicle3D->statusFor($vehicle);
        $published = $vehicle->threeDSettings?->published_model_id;
        $newestOriginal = $models->firstWhere('kind', VehicleModel::KIND_ORIGINAL);
        $lastRun = $newestOriginal ? $runs->firstWhere('source_model_id', $newestOriginal->id) : null;

        // Models waiting for a decision: newest first, never the live one.
        $toApprove = $models->first(fn (VehicleModel $model) => $model->status === VehicleModel::STATUS_AWAITING_APPROVAL);
        $toPublish = $models->first(fn (VehicleModel $model) => $model->status === VehicleModel::STATUS_APPROVED && $model->id !== $published);

        [$status, $tone, $next, $step, $nextModel] = match (true) {
            $pending !== null => ['Processing', 'processing', $pending->status === ModelOptimization::STATUS_RUNNING
                ? 'Wait: an optimised copy is being made.'
                : 'Wait for the optimisation to start, or cancel it.', 3, null],
            // Live on the website: that is the status, even if another
            // (e.g. the original of a published copy) still waits for a decision.
            $published !== null && $live['available'] => ($toApprove ?? $toPublish) !== null
                ? ['Published', 'published', 'Published. Another model is waiting for review (optional).', 5, $toApprove ?? $toPublish]
                : ['Published', 'published', 'Nothing to do. Add a new model to replace it.', 5, null],
            $toApprove !== null => ['Needs review', 'needs-review', 'Preview the model, then approve it.', 3, $toApprove],
            $toPublish !== null => ['Needs review', 'needs-review', 'Publish the approved model.', 4, $toPublish],
            $newestOriginal?->status === VehicleModel::STATUS_INVALID => ['Failed', 'failed', 'The model failed validation. Add a corrected file.', 2, $newestOriginal],
            $lastRun?->status === ModelOptimization::STATUS_FAILED => ['Failed', 'failed', 'The last optimisation failed. Open the model to retry.', 3, $newestOriginal],
            default => ['Not added', 'not-added', 'Add a model.', 1, null],
        };

        [$website, $websiteTone] = $this->website($vehicle, $live, $published !== null);

        return [
            'status' => $status,
            'tone' => $tone,
            'next' => $next,
            'step' => $step,
            'website' => $website,
            'websiteTone' => $websiteTone,
            'pending' => $pending,
            'idleWorker' => $pending?->status === ModelOptimization::STATUS_QUEUED
                && $pending->created_at->lt(now()->subSeconds(self::IDLE_WORKER_SECONDS)),
            'nextModel' => $nextModel,
        ];
    }

    /**
     * What visitors see, distinguishing a model published here, the Jesko's
     * existing public (fallback) file, a reserved studio and a missing file.
     *
     * @return array{0: string, 1: string}
     */
    private function website(Vehicle $vehicle, array $live, bool $hasPublished): array
    {
        if ($vehicle->has_3d_experience) {
            return match ($live['label']) {
                'Dedicated experience' => ['Shows the model published here.', 'published'],
                'Dedicated experience (fallback file)' => ['Shows the existing public model file (not managed here yet).', 'fallback'],
                default => ['Model file missing: the 3D experience cannot load.', 'failed'],
            };
        }

        return match (true) {
            $live['available'] => ['Shows the model published here.', 'published'],
            $hasPublished => ['Model file missing: the studio shows “3D model reserved”.', 'failed'],
            default => ['Shows “3D model reserved” (no model yet).', 'not-added'],
        };
    }
}
