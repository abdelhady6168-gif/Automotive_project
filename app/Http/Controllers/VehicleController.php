<?php

namespace App\Http\Controllers;

use App\Http\Requests\VehicleFilterRequest;
use App\Models\Category;
use App\Models\Vehicle;
use App\Services\VehicleService;
use Illuminate\View\View;

/**
 * Vehicle pages. Laravel's naming convention: index() lists the vehicles,
 * show() (Stage 5) displays one vehicle. Routes: vehicles.index / vehicles.show.
 */
class VehicleController extends Controller
{
    /**
     * The complete archive: /vehicles (concept: src/pages/VehicleDirectoryPage.tsx).
     *
     * Same filtering as the category pages, but across all 33 vehicles and with
     * an extra Category filter, e.g. /vehicles?category=sports&maker=bmw&sort=power
     */
    public function index(VehicleFilterRequest $request, VehicleService $vehicleService): View|string
    {
        // Unlike a category page, the category here is chosen by the visitor
        // (?category=...), so the filters are used as they are, not forCategory().
        $filters = $request->filters();

        $view = view('pages.vehicle-directory', [
            'filters' => $filters,
            'vehicles' => $vehicleService->filter($filters),
            'archiveSize' => Vehicle::count(), // "/ 33", "Search all 33 vehicles", "… / 33 in archive"
            'categories' => Category::query()->orderBy('sort_order')->get(),
            'manufacturers' => $vehicleService->manufacturersFor(), // all eleven
            // "Reset filters" also appears when only a category is chosen.
            // (VehicleFilters::isCustomised() leaves the category out on purpose,
            // because on a category page the URL fixes it.)
            'hasActiveFilters' => $filters->isCustomised() || $filters->getCategorySlug() !== null,
        ]);

        // Live filtering (Stage 4B) asks for just the results with the X-Fragment header.
        return $view->fragmentIf($request->hasHeader('X-Fragment'), 'vehicle-results');
    }
}
