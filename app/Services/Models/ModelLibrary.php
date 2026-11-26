<?php

namespace App\Services\Models;

use App\Jobs\OptimizeVehicleModel;
use App\Models\ModelOptimization;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Vehicle3DSetting;
use App\Models\VehicleModel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The 3D model workflow. Controllers call these methods; every state change
 * of a model happens here, inside database transactions:
 *
 *   register()/upload()   new ORIGINAL -> validate() -> awaiting approval (or invalid)
 *                         -> larger than the threshold? queue automatic optimisation
 *   queueOptimization()   -> the OptimizeVehicleModel job -> runOptimization():
 *                         a NEW optimised file and row (the original is only read)
 *   approve()/reject()    the administrator's decision after previewing
 *   publish()             make an APPROVED model the live one (remembers the previous one)
 *   rollBack()            switch back to the previous live model
 *   unpublish()           take the model off the website
 *   delete()              remove an unused model and the files WE created
 *
 * Rules that protect the website:
 *   - originals are never modified or overwritten (optimisation writes a new file);
 *   - only approved, valid models whose file exists can be published;
 *   - a failed or interrupted optimisation never touches the published model;
 *   - the published (and the previous) model cannot be deleted;
 *   - registered files (public/models) are never deleted.
 */
class ModelLibrary
{
    public function __construct(
        private ModelFiles $files,
        private ModelInspector $inspector,
        private NodeScript $node,
    ) {}

    // ---------------------------------------------------------------- adding

    /** Registers a .glb that already exists in public/models (no copy is made). */
    public function register(Vehicle $vehicle, string $path): VehicleModel
    {
        if (! in_array($path, $this->files->registrableFiles(), true)) {
            throw ValidationException::withMessages(['path' => 'Choose one of the listed model files.']);
        }
        if (VehicleModel::where('path', $path)->exists()) {
            throw ValidationException::withMessages(['path' => 'This file is already registered.']);
        }

        $model = $this->createOriginal($vehicle, $path, basename($path), VehicleModel::SOURCE_REGISTERED);

        return $this->validateAndDecide($model);
    }

    /** Stores an uploaded .glb (already checked by the Form Request) as a new original. */
    public function upload(Vehicle $vehicle, UploadedFile $file): VehicleModel
    {
        $path = $this->files->storeUpload($file, $vehicle);

        try {
            $model = $this->createOriginal($vehicle, $path, $file->getClientOriginalName(), VehicleModel::SOURCE_UPLOADED);
        } catch (Throwable $exception) {
            $this->files->delete($path); // no orphaned file if the row cannot be saved
            throw $exception;
        }

        return $this->validateAndDecide($model);
    }

    private function createOriginal(Vehicle $vehicle, string $path, string $filename, string $source): VehicleModel
    {
        $absolute = $this->files->absolutePath($path);

        return $vehicle->models()->create([
            'kind' => VehicleModel::KIND_ORIGINAL,
            'source' => $source,
            'path' => $path,
            'original_filename' => mb_substr($filename, 0, 255),
            'size_bytes' => filesize($absolute),
            'sha256' => hash_file('sha256', $absolute),
            'status' => VehicleModel::STATUS_AWAITING_APPROVAL,
        ]);
    }

    /**
     * Full validation, then the size rule: a valid original LARGER than the
     * threshold is optimised automatically with the default profile. Smaller
     * ones are ready for preview and approval as they are. Vehicles with a
     * dedicated experience (the Jesko) are never optimised automatically:
     * their scripts depend on the exact file.
     */
    private function validateAndDecide(VehicleModel $model): VehicleModel
    {
        $this->validate($model);

        if ($this->shouldOptimizeAutomatically($model)) {
            $profile = config('vehicle_3d.models.default_profile');
            $this->queueOptimization($model, ['profile' => $profile, ...$this->profileSettings($profile)], 'automatic', null);
        }

        return $model->fresh();
    }

    /** Runs the full check and stores the results on the model. */
    public function validate(VehicleModel $model): VehicleModel
    {
        $result = $this->inspector->inspect($this->files->absolutePath($model->path));

        $model->forceFill([
            ...$result['attributes'],
            'validated_at' => now(),
            'validation_error' => $result['error'],
            'status' => $result['valid'] ? VehicleModel::STATUS_AWAITING_APPROVAL : VehicleModel::STATUS_INVALID,
        ])->save();

        return $model;
    }

    public function thresholdBytes(): int
    {
        return (int) round((float) config('vehicle_3d.models.optimization_threshold_mb') * 1048576);
    }

    public function shouldOptimizeAutomatically(VehicleModel $model): bool
    {
        return $model->isOriginal()
            && $model->status !== VehicleModel::STATUS_INVALID
            && ! $model->vehicle->has_3d_experience
            && $model->size_bytes > $this->thresholdBytes();   // exact bytes, not rounded
    }

    // ---------------------------------------------------------- optimisation

    /** @return array{texture: int, geometry: int, compression: string} */
    public function profileSettings(string $profile): array
    {
        $settings = config("vehicle_3d.profiles.{$profile}") ?? config('vehicle_3d.profiles.balanced');

        return ['texture' => $settings['texture'], 'geometry' => $settings['geometry'], 'compression' => $settings['compression']];
    }

    /**
     * Records an optimisation request and puts it on the queue. The work
     * itself happens later in the queue worker (OptimizeVehicleModel).
     */
    public function queueOptimization(VehicleModel $source, array $settings, string $trigger, ?User $user): ModelOptimization
    {
        if (! $source->isOriginal()) {
            throw ValidationException::withMessages(['model' => 'Optimise the original; an optimised copy is not optimised again.']);
        }
        if ($source->status === VehicleModel::STATUS_INVALID) {
            throw ValidationException::withMessages(['model' => 'An invalid model cannot be optimised.']);
        }
        if ($source->optimizations()->whereIn('status', [ModelOptimization::STATUS_QUEUED, ModelOptimization::STATUS_RUNNING])->exists()) {
            throw ValidationException::withMessages(['model' => 'This model is already being optimised.']);
        }

        $optimization = $source->optimizations()->create([
            'user_id' => $user?->id,
            'trigger' => $trigger,
            'profile' => $settings['profile'],
            'texture_size' => $settings['texture'],
            'geometry_percent' => $settings['geometry'],
            'compression' => $settings['compression'],
            'status' => ModelOptimization::STATUS_QUEUED,
            'size_before' => $source->size_bytes,
            'triangles_before' => $source->triangle_count,
        ]);

        OptimizeVehicleModel::dispatch($optimization->id);

        return $optimization;
    }

    /**
     * Called by the queue job. Writes an optimised COPY, verifies it with the
     * full validation, and only then creates the optimised model (awaiting
     * approval). On any failure the copy is deleted and the run is marked
     * failed; the original and the published model are never touched.
     */
    public function runOptimization(ModelOptimization $optimization): void
    {
        // queued -> running in ONE conditional update: if the run was cancelled
        // a moment ago (or another worker took it), nothing happens.
        $claimed = ModelOptimization::whereKey($optimization->id)
            ->where('status', ModelOptimization::STATUS_QUEUED)
            ->update(['status' => ModelOptimization::STATUS_RUNNING, 'started_at' => now()]);
        if ($claimed === 0) {
            return;
        }
        $optimization->refresh();

        $source = $optimization->sourceModel;
        $vehicle = $source->vehicle;
        $outputPath = null;

        try {
            $sourceAbsolute = $this->files->absolutePath($source->path);
            if (! is_file($sourceAbsolute) || hash_file('sha256', $sourceAbsolute) !== $source->sha256) {
                throw new \RuntimeException('The original file is missing or has changed since it was registered.');
            }

            $outputPath = $this->files->newOptimizedPath($vehicle);
            $result = $this->node->run('optimize.mjs', [
                '--input', $sourceAbsolute,
                '--output', $this->files->absolutePath($outputPath),
                '--texture', (string) $optimization->texture_size,
                '--geometry', (string) $optimization->geometry_percent,
                '--compression', $optimization->compression,
            ], (int) config('vehicle_3d.models.optimization_timeout'));

            $report = $this->inspector->lastJsonLine($result->output());
            if (! is_array($report) || ! ($report['ok'] ?? false)) {
                throw new \RuntimeException('The optimisation tool failed: '.($report['error'] ?? NodeScript::shortError($result) ?: 'no report was produced').'.');
            }
            if (! $this->files->exists($outputPath)) {
                throw new \RuntimeException('The optimisation tool reported success but wrote no file.');
            }

            // Independent verification of the output: the same full check as any original.
            $check = $this->inspector->inspect($this->files->absolutePath($outputPath));
            if (! $check['valid']) {
                throw new \RuntimeException('The optimised file failed validation: '.$check['error']);
            }

            $absolute = $this->files->absolutePath($outputPath);
            DB::transaction(function () use ($optimization, $source, $vehicle, $outputPath, $absolute, $check, $report) {
                $optimized = $vehicle->models()->create([
                    'kind' => VehicleModel::KIND_OPTIMIZED,
                    'source' => VehicleModel::SOURCE_OPTIMIZATION,
                    'path' => $outputPath,
                    'original_filename' => pathinfo($source->original_filename, PATHINFO_FILENAME).'-optimized.glb',
                    'size_bytes' => filesize($absolute),
                    'sha256' => hash_file('sha256', $absolute),
                    'status' => VehicleModel::STATUS_AWAITING_APPROVAL,
                    ...$check['attributes'],
                    'validated_at' => now(),
                ]);
                $optimized->parent()->associate($source)->save();

                $optimization->update([
                    'status' => ModelOptimization::STATUS_SUCCEEDED,
                    'result_model_id' => $optimized->id,
                    'finished_at' => now(),
                    'duration_ms' => (int) $optimization->started_at->diffInMilliseconds(now()),
                    'size_after' => $optimized->size_bytes,             // measured, not just reported
                    'triangles_after' => $optimized->triangle_count,    // from the verification
                    'textures_resized' => (int) ($report['texturesResized'] ?? 0),
                    'steps' => $report['steps'] ?? [],
                ]);
            });
        } catch (Throwable $exception) {
            $this->files->delete($outputPath); // only ever our new copy
            $this->markFailed($optimization, $exception->getMessage());
        }
    }

    /**
     * Cancels a run that has NOT started yet. The check and the change are a
     * single conditional update, so a run a worker has just started can never
     * be cancelled half-way (it finishes or fails on its own). Nothing else is
     * touched: no file, no model, nothing published. If the queue worker
     * later picks up the job, OptimizeVehicleModel sees the run is no longer
     * queued and does nothing.
     */
    public function cancel(ModelOptimization $optimization, User $user): void
    {
        $cancelled = ModelOptimization::whereKey($optimization->id)
            ->where('status', ModelOptimization::STATUS_QUEUED)
            ->update([
                'status' => ModelOptimization::STATUS_CANCELLED,
                'finished_at' => now(),
                'error' => 'Cancelled by '.$user->name.' before it started.',
            ]);

        if ($cancelled === 0) {
            throw ValidationException::withMessages(['model' => 'Only an optimisation that is still waiting in the queue can be cancelled. This one has already started or finished.']);
        }
    }

    public function markFailed(ModelOptimization $optimization, string $error): void
    {
        $optimization->refresh();
        if (in_array($optimization->status, [ModelOptimization::STATUS_SUCCEEDED, ModelOptimization::STATUS_CANCELLED], true)) {
            return;
        }
        $optimization->update([
            'status' => ModelOptimization::STATUS_FAILED,
            'finished_at' => now(),
            'duration_ms' => $optimization->started_at ? (int) $optimization->started_at->diffInMilliseconds(now()) : null,
            'error' => mb_substr($error, 0, 2000),
        ]);
    }

    /**
     * A run still "running" long after the time limit was interrupted (e.g.
     * the worker was stopped). Marks such runs as failed so they can be retried.
     */
    public function failInterruptedRuns(): void
    {
        $limit = now()->subSeconds((int) config('vehicle_3d.models.optimization_timeout') + 120);

        ModelOptimization::where('status', ModelOptimization::STATUS_RUNNING)
            ->where('started_at', '<', $limit)
            ->get()
            ->each(fn (ModelOptimization $run) => $this->markFailed($run, 'Interrupted: the optimisation did not finish within its time limit (was the queue worker stopped?).'));
    }

    // ------------------------------------------------------------ decisions

    public function approve(VehicleModel $model, User $user): void
    {
        if (! $model->isValid()) {
            throw ValidationException::withMessages(['model' => 'Only a model that passed validation can be approved.']);
        }
        $model->forceFill(['status' => VehicleModel::STATUS_APPROVED, 'approved_at' => now(), 'approved_by' => $user->id, 'rejected_at' => null])->save();
    }

    public function reject(VehicleModel $model): void
    {
        if ($this->isInUse($model)) {
            throw ValidationException::withMessages(['model' => 'The published model cannot be rejected. Publish another model or take it off the website first.']);
        }
        if ($model->status === VehicleModel::STATUS_INVALID) {
            throw ValidationException::withMessages(['model' => 'An invalid model needs no decision.']);
        }
        $model->forceFill(['status' => VehicleModel::STATUS_REJECTED, 'rejected_at' => now(), 'approved_at' => null, 'approved_by' => null])->save();
    }

    /** Makes an approved model the live one. The model live until now becomes "previous". */
    public function publish(VehicleModel $model): void
    {
        if ($model->status !== VehicleModel::STATUS_APPROVED) {
            throw ValidationException::withMessages(['model' => 'Only an approved model can be published. Preview it and approve it first.']);
        }
        $this->assertFileIntact($model);

        DB::transaction(function () use ($model) {
            $settings = $this->settingsFor($model->vehicle);
            if ($settings->published_model_id === $model->id) {
                return;
            }
            $settings->previous_model_id = $settings->published_model_id;
            $settings->published_model_id = $model->id;
            $settings->published_at = now();
            $settings->save();
        });
    }

    /** Switches back to the model that was live before. */
    public function rollBack(Vehicle $vehicle): void
    {
        $settings = $this->settingsFor($vehicle);
        $previous = $settings->previousModel;
        if ($previous === null) {
            throw ValidationException::withMessages(['model' => 'There is no previous model to roll back to.']);
        }
        if ($previous->status !== VehicleModel::STATUS_APPROVED) {
            throw ValidationException::withMessages(['model' => 'The previous model is no longer approved and cannot be restored.']);
        }
        $this->assertFileIntact($previous);

        DB::transaction(function () use ($settings, $previous) {
            $settings->previous_model_id = $settings->published_model_id;
            $settings->published_model_id = $previous->id;
            $settings->published_at = now();
            $settings->save();
        });
    }

    /** Takes the model off the website (it stays available for re-publishing). */
    public function unpublish(Vehicle $vehicle): void
    {
        $settings = $this->settingsFor($vehicle);
        if ($settings->published_model_id === null) {
            return;
        }
        $settings->previous_model_id = $settings->published_model_id;
        $settings->published_model_id = null;
        $settings->published_at = null;
        $settings->save();
    }

    /**
     * Deletes a model that is not in use, with its optimised copies. Only
     * files this application created are deleted; registered files stay.
     */
    public function delete(VehicleModel $model): void
    {
        $affected = collect([$model])->merge($model->optimizedVersions()->get());
        foreach ($affected as $candidate) {
            if ($this->isInUse($candidate)) {
                throw ValidationException::withMessages(['model' => 'This model (or one of its optimised copies) is published or kept for rollback, so it cannot be deleted.']);
            }
        }
        if ($model->optimizations()->whereIn('status', [ModelOptimization::STATUS_QUEUED, ModelOptimization::STATUS_RUNNING])->exists()) {
            throw ValidationException::withMessages(['model' => 'Wait until the optimisation of this model has finished.']);
        }

        $paths = $affected->pluck('path');
        DB::transaction(fn () => $model->delete()); // copies and history follow by cascade
        $paths->each(fn (string $path) => $this->files->delete($path));
    }

    /**
     * Figures for the admin dashboard, counted from the database.
     *
     * @return array{awaiting: int, toOptimize: int, failed: int}
     */
    public function dashboardCounts(): array
    {
        $originals = VehicleModel::with(['vehicle', 'optimizations'])
            ->where('kind', VehicleModel::KIND_ORIGINAL)
            ->where('status', '!=', VehicleModel::STATUS_INVALID)
            ->get();

        return [
            'awaiting' => VehicleModel::where('status', VehicleModel::STATUS_AWAITING_APPROVAL)->count(),
            // Larger than the threshold, not a dedicated experience, and no successful optimisation yet.
            'toOptimize' => $originals->filter(fn (VehicleModel $model) => $this->shouldOptimizeAutomatically($model)
                && ! $model->optimizations->contains('status', ModelOptimization::STATUS_SUCCEEDED))->count(),
            // Originals whose most recent optimisation failed.
            'failed' => $originals->filter(fn (VehicleModel $model) => $model->optimizations->first()?->status === ModelOptimization::STATUS_FAILED)->count(),
        ];
    }

    /** Published or kept as the rollback target? */
    public function isInUse(VehicleModel $model): bool
    {
        return Vehicle3DSetting::where('published_model_id', $model->id)->orWhere('previous_model_id', $model->id)->exists();
    }

    /** The vehicle's settings row, created with its default preset if missing. */
    public function settingsFor(Vehicle $vehicle): Vehicle3DSetting
    {
        return $vehicle->threeDSettings()->firstOrCreate([], ['preset' => config('vehicle_3d.default_preset')]);
    }

    /** The file must still exist and be exactly the file that was validated. */
    private function assertFileIntact(VehicleModel $model): void
    {
        $absolute = $this->files->absolutePath($model->path);
        if (! is_file($absolute) || hash_file('sha256', $absolute) !== $model->sha256) {
            throw ValidationException::withMessages(['model' => 'The model file is missing or has changed since it was validated, so it cannot be published.']);
        }
    }
}
