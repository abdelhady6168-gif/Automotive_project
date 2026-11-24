<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ManufacturerRequest;
use App\Models\Manufacturer;
use App\Services\ActivityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Manufacturer management: /admin/manufacturers (resource controller).
 * The manufacturer's milestones are managed from its show() page,
 * through Admin\ManufacturerMilestoneController.
 */
class ManufacturerController extends Controller
{
    /** GET /admin/manufacturers */
    public function index(): View
    {
        return view('admin.manufacturers.index', [
            'manufacturers' => Manufacturer::withCount(['vehicles', 'milestones'])
                ->with('page:id,manufacturer_id') // only to know whether page content exists
                ->orderBy('sort_order')
                ->get(),
        ]);
    }

    /** GET /admin/manufacturers/create */
    public function create(): View
    {
        return view('admin.manufacturers.create', [
            'manufacturer' => new Manufacturer(['sort_order' => ManufacturerRequest::nextSortOrder()]),
        ]);
    }

    /** POST /admin/manufacturers */
    public function store(ManufacturerRequest $request, ActivityLog $activityLog): RedirectResponse
    {
        $manufacturer = Manufacturer::create($request->validated());

        $activityLog->record('created', 'manufacturer', $manufacturer->name, route('admin.manufacturers.show', $manufacturer));

        return redirect()
            ->route('admin.manufacturers.show', $manufacturer)
            ->with('status', "Manufacturer “{$manufacturer->name}” created.");
    }

    /** GET /admin/manufacturers/{manufacturer} — details, vehicles and milestones. */
    public function show(Manufacturer $manufacturer): View
    {
        $manufacturer->load([
            'milestones', // already in display order (see Manufacturer::milestones())
            'page:id,manufacturer_id',
            'vehicles' => fn ($query) => $query->with('category')->orderBy('sort_order'),
        ]);

        return view('admin.manufacturers.show', ['manufacturer' => $manufacturer]);
    }

    /** GET /admin/manufacturers/{manufacturer}/edit */
    public function edit(Manufacturer $manufacturer): View
    {
        return view('admin.manufacturers.edit', ['manufacturer' => $manufacturer]);
    }

    /** PUT /admin/manufacturers/{manufacturer} */
    public function update(ManufacturerRequest $request, Manufacturer $manufacturer, ActivityLog $activityLog): RedirectResponse
    {
        $manufacturer->update($request->validated());

        $activityLog->record('updated', 'manufacturer', $manufacturer->name, route('admin.manufacturers.show', $manufacturer));

        return redirect()
            ->route('admin.manufacturers.show', $manufacturer)
            ->with('status', 'Changes saved.');
    }

    /**
     * DELETE /admin/manufacturers/{manufacturer} — only without vehicles.
     * Its milestones and page content are deleted with it by the database
     * (cascadeOnDelete on manufacturer_milestones and manufacturer_pages).
     */
    public function destroy(Manufacturer $manufacturer, ActivityLog $activityLog): RedirectResponse
    {
        $vehicleCount = $manufacturer->vehicles()->count();
        if ($vehicleCount > 0) {
            return back()->with('error', "“{$manufacturer->name}” cannot be deleted: {$vehicleCount} "
                .str('vehicle')->plural($vehicleCount).' still belong to it. Remove or reassign them first.');
        }

        $name = $manufacturer->name;
        $manufacturer->delete();

        $activityLog->record('deleted', 'manufacturer', $name);

        return redirect()
            ->route('admin.manufacturers.index')
            ->with('status', "Manufacturer “{$name}” deleted.");
    }
}
