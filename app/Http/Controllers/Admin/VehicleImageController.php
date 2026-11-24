<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\VehicleImageRequest;
use App\Models\Vehicle;
use App\Models\VehicleImage;
use App\Services\ActivityLog;
use App\Services\VehicleImageStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * A vehicle's photographs, nested inside the vehicle:
 *   /admin/vehicles/{vehicle}/images/create, …/{image}/edit, …/{image}/move
 *
 * The routes are scoped: Laravel finds {image} through $vehicle->images(),
 * so a photograph of another vehicle gives 404 and can never be changed
 * through a manipulated address.
 *
 * Files and rows are kept consistent: a new file is saved (and checked)
 * first; the database is changed inside a transaction; an old file is only
 * deleted once the database change has succeeded, and only if it was an
 * upload (VehicleImageStorage never deletes committed images).
 *
 * Exterior and interior photographs are ordered separately (sort_order
 * 1, 2, 3… within each type). The first exterior one is the page's hero.
 */
class VehicleImageController extends Controller
{
    /** Common credit sources and licences, offered as suggestions in the form. */
    private function suggestions(): array
    {
        return [
            'sources' => VehicleImage::query()->distinct()->orderBy('source_name')->pluck('source_name'),
            'licenses' => VehicleImage::query()->distinct()->orderBy('license')->pluck('license'),
        ];
    }

    /** GET /admin/vehicles/{vehicle}/images/create?type=interior */
    public function create(Request $request, Vehicle $vehicle): View
    {
        $type = $request->query('type') === VehicleImage::TYPE_INTERIOR ? VehicleImage::TYPE_INTERIOR : VehicleImage::TYPE_EXTERIOR;

        return view('admin.vehicle-images.create', [
            'vehicle' => $vehicle,
            'image' => new VehicleImage(['type' => $type]),
            ...$this->suggestions(),
        ]);
    }

    /** POST /admin/vehicles/{vehicle}/images — upload a new photograph (added at the end of its type). */
    public function store(VehicleImageRequest $request, Vehicle $vehicle, VehicleImageStorage $storage, ActivityLog $activityLog): RedirectResponse
    {
        $data = $request->validated();

        // 1. Save the file first. If this fails, nothing has changed yet.
        $path = $storage->store($request->file('photo'), $vehicle);

        // 2. Then the database row. If that fails, remove the file again,
        //    so no orphaned file is left behind.
        try {
            $image = DB::transaction(fn () => $vehicle->images()->create([
                ...Arr::except($data, ['photo']),
                'path' => $path,
                'sort_order' => $vehicle->images()->where('type', $data['type'])->max('sort_order') + 1,
            ]));
        } catch (Throwable $exception) {
            $storage->delete($path);
            throw $exception;
        }

        $activityLog->record('added a photograph to', 'vehicle', $vehicle->fullName(), route('admin.vehicles.show', $vehicle));

        return redirect()
            ->to(route('admin.vehicles.show', $vehicle).'#photographs')
            ->with('status', ucfirst($image->type)." photograph added as number {$image->sort_order}.");
    }

    /** GET /admin/vehicles/{vehicle}/images/{image}/edit */
    public function edit(Vehicle $vehicle, VehicleImage $image, VehicleImageStorage $storage): View
    {
        return view('admin.vehicle-images.edit', [
            'vehicle' => $vehicle,
            'image' => $image,
            'isUploaded' => $storage->isUploaded($image->path),
            ...$this->suggestions(),
        ]);
    }

    /**
     * PUT /admin/vehicles/{vehicle}/images/{image} — change the description
     * and credits, and optionally replace the file.
     */
    public function update(VehicleImageRequest $request, Vehicle $vehicle, VehicleImage $image, VehicleImageStorage $storage, ActivityLog $activityLog): RedirectResponse
    {
        $data = Arr::except($request->validated(), ['photo']);
        $oldPath = $image->path;

        // 1. A replacement file is saved and checked BEFORE anything else changes.
        $newPath = $request->hasFile('photo') ? $storage->store($request->file('photo'), $vehicle) : null;

        // 2. Update the row. If that fails, the new file is removed and the
        //    old file (still referenced by the row) is untouched.
        try {
            DB::transaction(fn () => $image->update([...$data, 'path' => $newPath ?? $oldPath]));
        } catch (Throwable $exception) {
            $storage->delete($newPath);
            throw $exception;
        }

        // 3. Only now is the old file no longer needed. Committed images
        //    (images/…) are never deleted: delete() ignores them.
        if ($newPath !== null) {
            $storage->delete($oldPath);
        }

        $activityLog->record($newPath ? 'replaced a photograph of' : 'updated a photograph of', 'vehicle', $vehicle->fullName(), route('admin.vehicles.show', $vehicle));

        return redirect()
            ->to(route('admin.vehicles.show', $vehicle).'#photographs')
            ->with('status', $newPath ? 'Photograph replaced.' : 'Photograph details saved.');
    }

    /** DELETE /admin/vehicles/{vehicle}/images/{image} */
    public function destroy(Vehicle $vehicle, VehicleImage $image, VehicleImageStorage $storage, ActivityLog $activityLog): RedirectResponse
    {
        $path = $image->path;

        // Remove the row and close the gap in its type's order, together.
        DB::transaction(function () use ($vehicle, $image) {
            $image->delete();
            $this->renumber($vehicle, $image->type);
        });

        // After the database change succeeded: the file (uploads only).
        $storage->delete($path);

        $activityLog->record('removed a photograph from', 'vehicle', $vehicle->fullName(), route('admin.vehicles.show', $vehicle));

        return redirect()
            ->to(route('admin.vehicles.show', $vehicle).'#photographs')
            ->with('status', 'Photograph removed.');
    }

    /**
     * PATCH /admin/vehicles/{vehicle}/images/{image}/move  (direction=up|down)
     * Swaps the photograph with its neighbour of the SAME type, then
     * renumbers that type 1, 2, 3… The other type is not touched.
     */
    public function move(Request $request, Vehicle $vehicle, VehicleImage $image, ActivityLog $activityLog): RedirectResponse
    {
        $direction = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'];

        $moved = DB::transaction(function () use ($vehicle, $image, $direction) {
            $siblings = $this->ordered($vehicle, $image->type)->values();
            $index = $siblings->search(fn (VehicleImage $sibling) => $sibling->is($image));
            $target = $direction === 'up' ? $index - 1 : $index + 1;

            if (! isset($siblings[$target])) {
                return false; // already first (or last): nothing to do
            }

            // Swap the two positions in the list, then write 1, 2, 3… back.
            [$siblings[$index], $siblings[$target]] = [$siblings[$target], $siblings[$index]];
            $siblings->each(fn (VehicleImage $sibling, int $position) => $sibling->update(['sort_order' => $position + 1]));

            return true;
        });

        if ($moved) {
            $activityLog->record('reordered the photographs of', 'vehicle', $vehicle->fullName(), route('admin.vehicles.show', $vehicle));
        }

        return redirect()
            ->to(route('admin.vehicles.show', $vehicle).'#photographs')
            ->with('status', $moved ? 'Order changed.' : 'That photograph is already '.($direction === 'up' ? 'first.' : 'last.'));
    }

    /** The vehicle's photographs of one type, in display order. */
    private function ordered(Vehicle $vehicle, string $type)
    {
        return $vehicle->images()->where('type', $type)->reorder()->orderBy('sort_order')->orderBy('id')->get();
    }

    /** sort_order = 1, 2, 3… for one type, keeping the current order. */
    private function renumber(Vehicle $vehicle, string $type): void
    {
        $this->ordered($vehicle, $type)->each(fn (VehicleImage $image, int $index) => $image->update(['sort_order' => $index + 1]));
    }
}
