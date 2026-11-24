<?php

namespace App\Services;

use App\Models\AdminActivity;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Records what administrators do, for "Recent activity" on the dashboard.
 *
 * Controllers call it after a successful action, for example (later stages):
 *
 *     $activityLog->record('created', 'vehicle', $vehicle->fullName(), route('vehicles.show', $vehicle));
 *
 * Laravel creates this class for us when a controller method asks for it
 * (dependency injection), just like VehicleService.
 */
class ActivityLog
{
    /**
     * Saves one entry, attributed to the user who is signed in.
     *
     * action        what happened: "signed in", "created", "updated", "deleted"…
     * subjectType   what kind of item: "vehicle", "manufacturer"… (null for sign-in)
     * subjectLabel  its name at that moment, e.g. "Aston Martin DB12"
     * subjectUrl    a link to it, while it exists
     */
    public function record(
        string $action,
        ?string $subjectType = null,
        ?string $subjectLabel = null,
        ?string $subjectUrl = null,
    ): AdminActivity {
        return AdminActivity::create([
            'user_id' => Auth::id(),
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_label' => $subjectLabel,
            'subject_url' => $subjectUrl,
        ]);
    }

    /**
     * The newest entries first, with their administrator loaded.
     *
     * @return Collection<int, AdminActivity>
     */
    public function recent(int $limit = 8): Collection
    {
        return AdminActivity::with('user')
            ->latest('created_at')
            ->latest('id') // entries made in the same second keep their order
            ->limit($limit)
            ->get();
    }
}
