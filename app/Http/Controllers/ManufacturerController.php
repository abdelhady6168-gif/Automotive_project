<?php

namespace App\Http\Controllers;

use App\DTOs\VehicleFilters;
use App\Models\Manufacturer;
use App\Services\VehicleService;
use Illuminate\View\View;

/**
 * Manufacturer pages: /manufacturers/{slug} (concept: src/pages/PorschePage.tsx).
 *
 * One controller action and one Blade page serve every manufacturer. All the
 * content comes from the database:
 *   - manufacturers             name, number (sort_order), founded / founder / home
 *   - manufacturer_milestones   the timeline
 *   - manufacturer_pages        texts and photographs (Stage 5A)
 *   - vehicles                  the collection, through VehicleService
 * Only Porsche has page content so far; the other manufacturers show the 404 page.
 */
class ManufacturerController extends Controller
{
    public function show(Manufacturer $manufacturer, VehicleService $vehicleService): View
    {
        // Route model binding has already turned the slug into a Manufacturer
        // (an unknown slug never reaches this method: Laravel shows the 404).
        abort_unless($manufacturer->has_page, 404);

        // Eager loading: fetch the milestones, the page and its return category
        // now, in three small queries, instead of one by one inside the view.
        $manufacturer->load(['milestones', 'page.returnCategory']);

        // has_page is set, but no content has been written yet: still a 404.
        abort_if($manufacturer->page === null, 404);

        return view('pages.manufacturer', [
            'manufacturer' => $manufacturer,
            'page' => $manufacturer->page,
            'milestones' => $manufacturer->milestones, // already in display order (see Manufacturer::milestones())
            // The same filtering as the category pages and the directory, limited
            // to this manufacturer, in curated order (Porsche: 911 Carrera,
            // 911 GT3 RS, Taycan Turbo GT).
            'vehicles' => $vehicleService->filter(new VehicleFilters(manufacturerSlug: $manufacturer->slug)),
        ]);
    }
}
