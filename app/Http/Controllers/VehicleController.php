<?php

namespace App\Http\Controllers;

use App\Enums\VehicleTone;
use App\Http\Requests\VehicleFilterRequest;
use App\Models\Category;
use App\Models\Vehicle;
use App\Services\Vehicle3DService;
use App\Services\VehicleService;
use Illuminate\View\View;

/**
 * Vehicle pages. Laravel's naming convention: index() lists the vehicles,
 * show() (Stage 6) displays one vehicle. Routes: vehicles.index / vehicles.show.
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

    /**
     * One vehicle: /vehicles/{slug} (concept: src/pages/VehiclePage.tsx).
     *
     * A single reusable page for every vehicle except the Jesko; all content
     * comes from the vehicles and vehicle_images tables. An unknown slug never reaches this
     * method: the route's missing() handler shows "Unknown machine." instead.
     */
    public function show(Vehicle $vehicle, VehicleService $vehicleService, Vehicle3DService $vehicle3D): View
    {
        // The Jesko has its own dedicated 3D experience page.
        if ($vehicle->has_3d_experience) {
            return $this->experience($vehicle, $vehicle3D);
        }

        // Eager loading: everything the page needs, in a few queries.
        $vehicle->load(['manufacturer', 'category', 'exteriorImages', 'interiorImages']);

        $exterior = $vehicle->exteriorImages; // in display order (sort_order)
        $interior = $vehicle->interiorImages;

        return view('pages.vehicle', [
            'vehicle' => $vehicle,
            'tone' => VehicleTone::from($vehicle->tone),
            // How the concept distributes the photographs over the page:
            'heroImage' => $exterior->first(),          // 1st exterior: hero
            'designImages' => $exterior->slice(1, 2),   // 2nd–3rd: "Form follows the forces."
            'exteriorGallery' => $exterior->slice(3),   // the rest: 05 / Exterior gallery
            'interiorImage' => $interior->first(),      // 1st interior: 04 / Interior experience
            'interiorGallery' => $interior->slice(1),   // the rest: 06 / Interior gallery
            // Same manufacturer first, then same category (VehicleService, Stage 1).
            'related' => $vehicleService->relatedTo($vehicle, 3),
            // The eight-scene 3D studio: framing, model status and captions
            // (null for a vehicle without a studio entry in config/vehicle_3d.php).
            'studio' => $vehicle3D->studioFor($vehicle),
        ]);
    }

    /**
     * A dedicated vehicle experience page: /vehicles/koenigsegg-jesko
     * (concept: src/pages/JeskoPage.tsx). The texts come from the
     * vehicle_experiences table, the 3D model from config/vehicle_3d.php.
     */
    private function experience(Vehicle $vehicle, Vehicle3DService $vehicle3D): View
    {
        $vehicle->load(['manufacturer', 'category', 'exteriorImages', 'interiorImages', 'experience']);

        // A vehicle marked as having an experience, but without its content
        // or 3D entry, shows the "Road closed." page rather than a broken page.
        $experience3D = $vehicle3D->experienceFor($vehicle);
        abort_if($experience3D === null, 404);

        // The related vehicles, in the order the editorial content lists them.
        $relatedSlugs = array_column($vehicle->experience->related, 'slug');
        $relatedVehicles = Vehicle::whereIn('slug', $relatedSlugs)->get()->keyBy('slug');

        return view('pages.jesko', [
            'vehicle' => $vehicle,
            'experience' => $vehicle->experience,
            'experience3D' => $experience3D,
            'related' => collect($vehicle->experience->related)
                ->filter(fn (array $item) => $relatedVehicles->has($item['slug'])) // skip a deleted vehicle
                ->map(fn (array $item) => ['vehicle' => $relatedVehicles[$item['slug']], 'text' => $item['text']])
                ->values(),
        ]);
    }
}
