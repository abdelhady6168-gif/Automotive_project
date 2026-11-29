<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FramingRequest;
use App\Http\Requests\Admin\OptimizeModelRequest;
use App\Http\Requests\Admin\UploadModelRequest;
use App\Models\ModelOptimization;
use App\Models\Vehicle;
use App\Models\Vehicle3DSetting;
use App\Models\VehicleModel;
use App\Services\ActivityLog;
use App\Services\Models\ModelFiles;
use App\Services\Models\ModelLibrary;
use App\Services\Models\ModelOverview;
use App\Services\Models\ModelSizeCheck;
use App\Services\Vehicle3DService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 3D model management: /admin/models and /admin/models/{vehicle}.
 *
 * The controller only handles the HTTP side (input, redirects, messages,
 * activity log). The workflow rules live in App\Services\Models\ModelLibrary.
 */
class VehicleModelController extends Controller
{
    public function __construct(private ModelLibrary $library) {}

    /** GET /admin/models — every vehicle, its status in plain words and the next step. */
    public function index(ModelOverview $overview): View
    {
        $this->library->failInterruptedRuns();

        $vehicles = Vehicle::with(['manufacturer', 'threeDSettings.publishedModel', 'models.optimizations', 'experience'])
            ->orderBy('sort_order')
            ->get();

        return view('admin.models.index', [
            'rows' => $vehicles->map(fn (Vehicle $vehicle) => ['vehicle' => $vehicle, ...$overview->describe($vehicle, $vehicle->models)]),
            'thresholdBytes' => $this->library->thresholdBytes(),
        ]);
    }

    /** GET /admin/models/{vehicle} — models, preview, optimisation, framing, history. */
    public function show(Vehicle $vehicle, ModelFiles $files, Vehicle3DService $vehicle3D, ModelOverview $overview): View
    {
        $this->library->failInterruptedRuns();

        return $this->page($vehicle, $files, $vehicle3D, $overview);
    }

    /**
     * POST …/files/{model}/check-size — measure this file now and show framing
     * suggestions on the same page. Suggestion only: no row, file or session
     * entry is written and no activity is recorded. POST, so that a file is
     * measured only when an administrator asks for it.
     */
    public function checkSize(Vehicle $vehicle, VehicleModel $model, ModelSizeCheck $sizeCheck, ModelFiles $files, Vehicle3DService $vehicle3D, ModelOverview $overview): View|RedirectResponse
    {
        // A dedicated experience (the Jesko) has its own placement in jesko-experience.js.
        if ($vehicle->has_3d_experience) {
            return $this->back($vehicle, 'This vehicle has a dedicated experience; its size is not checked here.', 'error');
        }
        if (! $model->isValid()) {
            return $this->back($vehicle, 'Only a valid model can be checked.', 'error');
        }

        return $this->page($vehicle, $files, $vehicle3D, $overview, $sizeCheck->check($vehicle, $model));
    }

    /** @param  array<string, mixed>|null  $sizeCheck  the result of ModelSizeCheck, only right after "Check size" */
    private function page(Vehicle $vehicle, ModelFiles $files, Vehicle3DService $vehicle3D, ModelOverview $overview, ?array $sizeCheck = null): View
    {
        $vehicle->load(['manufacturer', 'experience', 'threeDSettings.publishedModel', 'threeDSettings.previousModel']);

        $models = $vehicle->models()->with(['optimizations.user', 'parent'])->get();
        $registered = VehicleModel::pluck('path')->all();

        return view('admin.models.show', [
            'vehicle' => $vehicle,
            'settings' => $vehicle->threeDSettings,
            'originals' => $models->where('kind', VehicleModel::KIND_ORIGINAL)->values(),
            'optimizedByParent' => $models->where('kind', VehicleModel::KIND_OPTIMIZED)->groupBy('parent_id'),
            'history' => ModelOptimization::with(['sourceModel', 'resultModel', 'user'])
                ->whereIn('source_model_id', $models->pluck('id'))
                ->latest('id')
                ->get(),
            'registrableFiles' => array_values(array_diff($files->registrableFiles(), $registered)),
            'status3D' => $vehicle3D->statusFor($vehicle),
            'framing' => $vehicle3D->framing($vehicle->threeDSettings),
            'fallback' => $vehicle->has_3d_experience ? (config('vehicle_3d.experiences')[$vehicle->slug]['model'] ?? null) : null,
            'thresholdBytes' => $this->library->thresholdBytes(),
            'uploadMaxMb' => UploadModelRequest::maxMegabytes(),
            'library' => $this->library,
            'overview' => $overview->describe($vehicle, $models),
            'sizeCheck' => $sizeCheck,
        ]);
    }

    /**
     * GET /admin/models/{vehicle}/status — a small JSON summary of the
     * optimisation runs; the page asks for it every few seconds while a run
     * is queued or running, and reloads itself when something changed.
     */
    public function status(Vehicle $vehicle): JsonResponse
    {
        $this->library->failInterruptedRuns();
        $runs = ModelOptimization::whereIn('source_model_id', $vehicle->models()->pluck('id'))->get(['id', 'status']);

        return response()->json([
            'pending' => $runs->whereIn('status', [ModelOptimization::STATUS_QUEUED, ModelOptimization::STATUS_RUNNING])->count(),
            'signature' => $runs->map(fn ($run) => $run->id.':'.$run->status)->implode(','),
        ]);
    }

    /** PUT /admin/models/{vehicle}/framing */
    public function updateFraming(FramingRequest $request, Vehicle $vehicle, ActivityLog $activityLog): RedirectResponse
    {
        // A dedicated experience (the Jesko) has its own camera path in jesko-experience.js.
        if ($vehicle->has_3d_experience) {
            return $this->back($vehicle, 'This vehicle has a dedicated experience; its camera path is not set here.', 'error');
        }
        $this->library->settingsFor($vehicle)->update($request->framing());
        $activityLog->record('updated the 3D framing of', 'vehicle', $vehicle->fullName(), route('admin.models.show', $vehicle));

        return $this->back($vehicle, 'Framing saved. The website uses it immediately.');
    }

    /**
     * PUT /admin/models/{vehicle}/lighting — the public studio's reflection
     * brightness for this vehicle (a multiplier, 0.25–2.50). "Reset to
     * default" stores NULL, so the vehicle follows the default (1.00×) again.
     */
    public function updateLighting(Request $request, Vehicle $vehicle, ActivityLog $activityLog): RedirectResponse
    {
        // A dedicated experience (the Jesko) has its own lighting in jesko-experience.js.
        if ($vehicle->has_3d_experience) {
            return $this->back($vehicle, 'This vehicle has a dedicated experience; its lighting is not set here.', 'error');
        }

        if ($request->input('action') === 'reset') {
            $value = null;
        } else {
            $validated = $request->validate([
                'reflection_brightness' => [
                    'required', 'numeric',
                    'min:'.Vehicle3DSetting::REFLECTION_BRIGHTNESS_MIN,
                    'max:'.Vehicle3DSetting::REFLECTION_BRIGHTNESS_MAX,
                    'multiple_of:0.05',
                ],
            ], [], ['reflection_brightness' => 'brightness']);
            $value = round((float) $validated['reflection_brightness'], 2);
        }

        $this->library->settingsFor($vehicle)->update(['reflection_brightness' => $value]);
        $activityLog->record('updated the public studio lighting of', 'vehicle', $vehicle->fullName(), route('admin.models.show', $vehicle));

        return $this->back($vehicle, $value === null
            ? 'Lighting reset to the default (1.00×). The website uses it immediately.'
            : 'Lighting saved ('.number_format($value, 2).'×). The website uses it immediately.');
    }

    /** POST /admin/models/{vehicle}/register — use a file already in public/models. */
    public function register(Request $request, Vehicle $vehicle, ActivityLog $activityLog): RedirectResponse
    {
        $request->validate(['path' => ['required', 'string', 'max:500']], ['path.required' => 'Choose a model file to register.']);

        $model = $this->library->register($vehicle, $request->input('path'));
        $activityLog->record('registered a 3D model for', 'vehicle', $vehicle->fullName(), route('admin.models.show', $vehicle));

        return $this->back($vehicle, $this->afterAddingMessage($model));
    }

    /** POST /admin/models/{vehicle}/upload */
    public function upload(UploadModelRequest $request, Vehicle $vehicle, ActivityLog $activityLog): RedirectResponse
    {
        $model = $this->library->upload($vehicle, $request->file('model_file'));
        $activityLog->record('uploaded a 3D model for', 'vehicle', $vehicle->fullName(), route('admin.models.show', $vehicle));

        return $this->back($vehicle, $this->afterAddingMessage($model));
    }

    /** POST …/files/{model}/optimize — queue a manual optimisation. */
    public function optimize(OptimizeModelRequest $request, Vehicle $vehicle, VehicleModel $model, ActivityLog $activityLog): RedirectResponse
    {
        $this->library->queueOptimization($model, $request->settings(), 'manual', $request->user());
        $activityLog->record('queued an optimisation for', 'vehicle', $vehicle->fullName(), route('admin.models.show', $vehicle));

        return $this->back($vehicle, 'Optimisation queued. It runs in the queue worker (composer run dev, or php artisan queue:work --timeout=1800); this page updates when it finishes.');
    }

    /** POST /admin/models/{vehicle}/runs/{optimization}/cancel — only while it is still queued. */
    public function cancel(Request $request, Vehicle $vehicle, ModelOptimization $optimization, ActivityLog $activityLog): RedirectResponse
    {
        // The run must belong to one of THIS vehicle's models (like scopeBindings for files).
        abort_unless($optimization->sourceModel?->vehicle_id === $vehicle->id, 404);

        $this->library->cancel($optimization, $request->user());
        $activityLog->record('cancelled an optimisation for', 'vehicle', $vehicle->fullName(), route('admin.models.show', $vehicle));

        return $this->back($vehicle, 'Optimisation cancelled. Nothing was changed: the model and the website are exactly as before.');
    }

    /**
     * POST …/files/{model}/approve
     *
     * "previewed" is set to 1 by the page script only after this file loaded
     * successfully in the 3D preview, so a model cannot be approved unseen
     * from the page.
     */
    public function approve(Request $request, Vehicle $vehicle, VehicleModel $model, ActivityLog $activityLog): RedirectResponse
    {
        $request->validate(['previewed' => ['accepted']], ['previewed.accepted' => 'Preview the model in the 3D viewer before approving it.']);
        $this->library->approve($model, $request->user());
        $activityLog->record('approved a 3D model of', 'vehicle', $vehicle->fullName(), route('admin.models.show', $vehicle));

        return $this->back($vehicle, 'Model approved. It can now be published.');
    }

    /** POST …/files/{model}/reject */
    public function reject(Vehicle $vehicle, VehicleModel $model, ActivityLog $activityLog): RedirectResponse
    {
        $this->library->reject($model);
        $activityLog->record('rejected a 3D model of', 'vehicle', $vehicle->fullName(), route('admin.models.show', $vehicle));

        return $this->back($vehicle, 'Model rejected. It stays listed but cannot be published.');
    }

    /** POST …/files/{model}/publish */
    public function publish(Vehicle $vehicle, VehicleModel $model, ActivityLog $activityLog): RedirectResponse
    {
        $this->library->publish($model);
        $activityLog->record('published a 3D model of', 'vehicle', $vehicle->fullName(), route('vehicles.show', $vehicle));

        return $this->back($vehicle, 'Published. The website now shows this model; the previous one is kept for rollback.');
    }

    /** POST /admin/models/{vehicle}/rollback */
    public function rollBack(Vehicle $vehicle, ActivityLog $activityLog): RedirectResponse
    {
        $this->library->rollBack($vehicle);
        $activityLog->record('rolled back the 3D model of', 'vehicle', $vehicle->fullName(), route('admin.models.show', $vehicle));

        return $this->back($vehicle, 'Rolled back: the previous model is live again.');
    }

    /** POST /admin/models/{vehicle}/unpublish */
    public function unpublish(Vehicle $vehicle, ActivityLog $activityLog): RedirectResponse
    {
        $this->library->unpublish($vehicle);
        $activityLog->record('unpublished the 3D model of', 'vehicle', $vehicle->fullName(), route('admin.models.show', $vehicle));

        return $this->back($vehicle, $vehicle->has_3d_experience
            ? 'Unpublished. The experience uses its fallback file again.'
            : 'Unpublished. The studio shows "3D model reserved" again.');
    }

    /** DELETE …/files/{model} */
    public function destroy(Vehicle $vehicle, VehicleModel $model, ActivityLog $activityLog): RedirectResponse
    {
        $registered = $model->source === VehicleModel::SOURCE_REGISTERED;
        $this->library->delete($model);
        $activityLog->record('deleted a 3D model of', 'vehicle', $vehicle->fullName(), route('admin.models.show', $vehicle));

        return $this->back($vehicle, $registered
            ? 'Registration removed. The file itself stays in public/models.'
            : 'Model and its file deleted.');
    }

    /** What happens next after adding a model, in words. */
    private function afterAddingMessage(VehicleModel $model): string
    {
        $size = VehicleModel::formatBytes($model->size_bytes);

        return match (true) {
            $model->status === VehicleModel::STATUS_INVALID => "Added ({$size}), but it failed validation: {$model->validation_error}",
            $model->optimizations()->exists() => "Added and validated ({$size}). It is larger than the ".VehicleModel::formatBytes($this->library->thresholdBytes()).' threshold, so an automatic optimisation (Balanced) has been queued.',
            $model->vehicle->has_3d_experience && $model->size_bytes > $this->library->thresholdBytes() => "Added and validated ({$size}). Vehicles with a dedicated experience are never optimised automatically; preview it, then approve and publish it, or optimise it manually.",
            default => "Added and validated ({$size}). It is within the size threshold, so no automatic optimisation is needed. Preview it, then approve and publish it.",
        };
    }

    private function back(Vehicle $vehicle, string $message, string $type = 'status'): RedirectResponse
    {
        return redirect()->route('admin.models.show', $vehicle)->with($type, $message);
    }
}
