<?php

namespace App\Http\Controllers\Admin;

use App\Enums\VehicleTone;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\VehicleRequest;
use App\Http\Requests\VehicleFilterRequest;
use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\Vehicle;
use App\Services\ActivityLog;
use App\Services\Models\ModelFiles;
use App\Services\Vehicle3DService;
use App\Services\VehicleImageStorage;
use App\Services\VehicleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Vehicle management: /admin/vehicles (resource controller).
 *
 * Stage 7C-1: the list (index) and the details page (show).
 * Stage 7C-2: create/store, edit/update and destroy.
 * Photographs are managed separately (Stage 7C-3).
 */
class VehicleController extends Controller
{
    /** Vehicles per page in the list. */
    private const PER_PAGE = 15;

    /**
     * GET /admin/vehicles?q=porsche&category=luxury&maker=porsche
     *
     * Reuses the public site's search and filters: VehicleFilterRequest
     * validates the query string, and VehicleService::filteredQuery() applies
     * exactly the same rules as the directory page. paginate() then fetches
     * only one page of rows and counts the total for the page links.
     */
    public function index(VehicleFilterRequest $request, VehicleService $vehicleService, Vehicle3DService $vehicle3D): View
    {
        $filters = $request->filters();

        $vehicles = $vehicleService->filteredQuery($filters)
            ->with(['category', 'threeDSettings.publishedModel']) // for the 3D column, without one query per row
            ->withCount(['exteriorImages', 'interiorImages'])
            ->paginate(self::PER_PAGE)
            ->withQueryString(); // keep ?q=…&category=… in the page links

        return view('admin.vehicles.index', [
            'vehicles' => $vehicles,
            'filters' => $filters,
            'categories' => Category::orderBy('sort_order')->get(['id', 'slug', 'name']),
            'manufacturers' => Manufacturer::orderBy('name')->get(['id', 'slug', 'name']),
            'totalVehicles' => Vehicle::count(),
            // The read-only 3D state of each vehicle on this page, keyed by id.
            'statuses' => $vehicles->getCollection()->mapWithKeys(fn (Vehicle $vehicle) => [$vehicle->id => $vehicle3D->statusFor($vehicle)]),
        ]);
    }

    /** GET /admin/vehicles/create — the empty form. */
    public function create(): View
    {
        return view('admin.vehicles.create', [
            'vehicle' => new Vehicle(['sort_order' => VehicleRequest::nextSortOrder()]),
            ...$this->formOptions(),
        ]);
    }

    /** POST /admin/vehicles — save a new vehicle. */
    public function store(VehicleRequest $request, ActivityLog $activityLog): RedirectResponse
    {
        $vehicle = new Vehicle();
        $this->fillFromRequest($vehicle, $request);
        $vehicle->has_3d_experience = false; // only the Jesko has a dedicated experience
        $vehicle->save();

        $activityLog->record('created', 'vehicle', $vehicle->fullName(), route('admin.vehicles.show', $vehicle));

        return redirect()
            ->route('admin.vehicles.show', $vehicle)
            ->with('status', "Vehicle “{$vehicle->fullName()}” created. Add its photographs next.");
    }

    /** GET /admin/vehicles/{vehicle} — every field, the photographs and the 3D state. */
    public function show(Vehicle $vehicle, Vehicle3DService $vehicle3D, VehicleImageStorage $imageStorage): View
    {
        // The photographs come back in display order (VehicleImage sort_order).
        $vehicle->load(['manufacturer', 'category', 'exteriorImages', 'interiorImages', 'threeDSettings.publishedModel']);

        return view('admin.vehicles.show', [
            'vehicle' => $vehicle,
            'status3D' => $vehicle3D->statusFor($vehicle),
            'imageStorage' => $imageStorage, // tells uploaded photographs from project files
        ]);
    }

    /** GET /admin/vehicles/{vehicle}/edit — the form, filled in. */
    public function edit(Vehicle $vehicle): View
    {
        return view('admin.vehicles.edit', ['vehicle' => $vehicle, ...$this->formOptions()]);
    }

    /** PUT /admin/vehicles/{vehicle} — save the changes (the slug never changes). */
    public function update(VehicleRequest $request, Vehicle $vehicle, ActivityLog $activityLog): RedirectResponse
    {
        $this->fillFromRequest($vehicle, $request);
        $vehicle->save();

        $activityLog->record('updated', 'vehicle', $vehicle->fullName(), route('admin.vehicles.show', $vehicle));

        return redirect()
            ->route('admin.vehicles.show', $vehicle)
            ->with('status', 'Changes saved.');
    }

    /**
     * DELETE /admin/vehicles/{vehicle}
     *
     * The database removes the vehicle's photograph rows (and an experience,
     * if any) together with it (cascadeOnDelete). Afterwards, the files of
     * photographs UPLOADED in the Admin Panel are deleted too; committed
     * files in public/images belong to the project and are never touched
     * (VehicleImageStorage::delete() ignores them). The same applies to 3D
     * models (Stage 7D): their rows go by cascade, then the uploaded and
     * optimised model files are deleted; registered files in public/models
     * are never touched (ModelFiles::delete() ignores them).
     */
    public function destroy(Vehicle $vehicle, ActivityLog $activityLog, VehicleImageStorage $storage, ModelFiles $modelFiles): RedirectResponse
    {
        // The Jesko's dedicated 3D experience depends on this exact vehicle.
        if ($vehicle->has_3d_experience) {
            return back()->with('error', "“{$vehicle->fullName()}” has a dedicated 3D experience and cannot be deleted.");
        }

        $name = $vehicle->fullName();
        $paths = $vehicle->images()->pluck('path'); // remembered before the rows disappear
        $modelPaths = $vehicle->models()->pluck('path');

        // A transaction: the deletion and its activity entry are saved
        // together. If either fails, neither happens.
        DB::transaction(function () use ($vehicle, $activityLog, $name) {
            $vehicle->delete();
            $activityLog->record('deleted', 'vehicle', $name);
        });

        // Only after the database change succeeded: remove uploaded files.
        $paths->each(fn (string $path) => $storage->delete($path));
        $modelPaths->each(fn (string $path) => $modelFiles->delete($path));

        return redirect()
            ->route('admin.vehicles.index')
            ->with('status', "Vehicle “{$name}” deleted.");
    }

    /**
     * Copies the validated form values onto the vehicle.
     *
     * fill() only accepts the columns listed in Vehicle::$fillable.
     * manufacturer_id and category_id are deliberately NOT in that list, so
     * the relationships are set explicitly with associate(), which stores
     * the related model's id in the foreign key column.
     */
    private function fillFromRequest(Vehicle $vehicle, VehicleRequest $request): void
    {
        $data = $request->validated();

        $vehicle->fill(Arr::except($data, ['manufacturer_id', 'category_id']));
        $vehicle->manufacturer()->associate(Manufacturer::findOrFail($data['manufacturer_id']));
        $vehicle->category()->associate(Category::findOrFail($data['category_id']));
    }

    /** The choices for the form's drop-down lists. */
    private function formOptions(): array
    {
        return [
            'manufacturers' => Manufacturer::orderBy('name')->get(['id', 'name']),
            'categories' => Category::orderBy('sort_order')->get(['id', 'name']),
            'tones' => VehicleTone::cases(),
        ];
    }
}
