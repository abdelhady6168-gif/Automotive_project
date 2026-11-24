<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\VehicleFilterRequest;
use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\Vehicle;
use App\Services\Vehicle3DService;
use App\Services\VehicleService;
use Illuminate\View\View;

/**
 * Vehicle management: /admin/vehicles (resource controller).
 *
 * Stage 7C-1: the list (index) and the details page (show).
 * Stage 7C-2 adds create/store/edit/update/destroy.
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
            ->with('category')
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

    /** GET /admin/vehicles/{vehicle} — every field, the photographs and the 3D state. */
    public function show(Vehicle $vehicle, Vehicle3DService $vehicle3D): View
    {
        // The photographs come back in display order (VehicleImage sort_order).
        $vehicle->load(['manufacturer', 'category', 'exteriorImages', 'interiorImages']);

        return view('admin.vehicles.show', [
            'vehicle' => $vehicle,
            'status3D' => $vehicle3D->statusFor($vehicle),
        ]);
    }
}
