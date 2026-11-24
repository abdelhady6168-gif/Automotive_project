<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ManufacturerMilestoneRequest;
use App\Models\Manufacturer;
use App\Models\ManufacturerMilestone;
use App\Services\ActivityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * A manufacturer's timeline milestones, nested in the manufacturer:
 *   /admin/manufacturers/{manufacturer}/milestones/create   …/{milestone}/edit
 *
 * Thanks to ->scoped() on the route, Laravel looks the milestone up through
 * $manufacturer->milestones(), so a milestone of another manufacturer gives 404.
 *
 * The public timeline is ordered by sort_order. After every change the
 * milestones are renumbered in year order, so the timeline always stays
 * chronological without the administrator managing positions by hand.
 */
class ManufacturerMilestoneController extends Controller
{
    public function create(Manufacturer $manufacturer): View
    {
        return view('admin.milestones.create', [
            'manufacturer' => $manufacturer,
            'milestone' => new ManufacturerMilestone(),
        ]);
    }

    public function store(ManufacturerMilestoneRequest $request, Manufacturer $manufacturer, ActivityLog $activityLog): RedirectResponse
    {
        // A transaction: the new row and the renumbering are saved together,
        // or (if anything fails) not at all.
        $milestone = DB::transaction(function () use ($request, $manufacturer) {
            // Creating through the relationship fills in manufacturer_id for us.
            $milestone = $manufacturer->milestones()->create([...$request->validated(), 'sort_order' => 0]);
            $this->renumberByYear($manufacturer);

            return $milestone;
        });

        $activityLog->record('created', 'milestone', $this->label($manufacturer, $milestone), route('admin.manufacturers.show', $manufacturer));

        return redirect()
            ->route('admin.manufacturers.show', $manufacturer)
            ->with('status', "Milestone “{$milestone->year} · {$milestone->title}” added.");
    }

    public function edit(Manufacturer $manufacturer, ManufacturerMilestone $milestone): View
    {
        return view('admin.milestones.edit', ['manufacturer' => $manufacturer, 'milestone' => $milestone]);
    }

    public function update(ManufacturerMilestoneRequest $request, Manufacturer $manufacturer, ManufacturerMilestone $milestone, ActivityLog $activityLog): RedirectResponse
    {
        DB::transaction(function () use ($request, $manufacturer, $milestone) {
            $milestone->update($request->validated());
            $this->renumberByYear($manufacturer); // the year may have changed
        });

        $activityLog->record('updated', 'milestone', $this->label($manufacturer, $milestone), route('admin.manufacturers.show', $manufacturer));

        return redirect()
            ->route('admin.manufacturers.show', $manufacturer)
            ->with('status', 'Milestone saved.');
    }

    public function destroy(Manufacturer $manufacturer, ManufacturerMilestone $milestone, ActivityLog $activityLog): RedirectResponse
    {
        $label = $this->label($manufacturer, $milestone);

        DB::transaction(function () use ($manufacturer, $milestone) {
            $milestone->delete();
            $this->renumberByYear($manufacturer); // close the gap
        });

        $activityLog->record('deleted', 'milestone', $label, route('admin.manufacturers.show', $manufacturer));

        return redirect()
            ->route('admin.manufacturers.show', $manufacturer)
            ->with('status', 'Milestone deleted.');
    }

    /**
     * sort_order = 1, 2, 3… in year order (earlier-created first for the same year).
     */
    private function renumberByYear(Manufacturer $manufacturer): void
    {
        $manufacturer->milestones()->reorder()->orderBy('year')->orderBy('id')->get()
            ->each(function (ManufacturerMilestone $milestone, int $index) {
                $milestone->update(['sort_order' => $index + 1]);
            });
    }

    /** "Porsche — 1948 The first Porsche", for the activity log. */
    private function label(Manufacturer $manufacturer, ManufacturerMilestone $milestone): string
    {
        return "{$manufacturer->name} — {$milestone->year} {$milestone->title}";
    }
}
