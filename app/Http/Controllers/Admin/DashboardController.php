<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\Vehicle;
use App\Models\VehicleImage;
use App\Services\ActivityLog;
use App\Services\Models\ModelLibrary;
use App\Services\Vehicle3DService;
use Illuminate\View\View;

/**
 * The Admin Panel's first page: /admin (route admin.dashboard).
 *
 * Every number is counted from the database when the page opens; nothing is
 * stored or typed in by hand. Only administrators get here: the route is
 * protected by the "auth" and "admin" middleware (routes/web.php).
 */
class DashboardController extends Controller
{
    public function __invoke(ActivityLog $activityLog, Vehicle3DService $vehicle3D, ModelLibrary $library): View
    {
        $models = $vehicle3D->modelCounts();
        $workflow = $library->dashboardCounts();

        return view('admin.dashboard', [
            'statistics' => [
                ['label' => 'Vehicles', 'value' => Vehicle::count()],
                ['label' => 'Manufacturers', 'value' => Manufacturer::count()],
                ['label' => 'Categories', 'value' => Category::count()],
                ['label' => 'Photographs', 'value' => VehicleImage::count()],
                ['label' => 'Interior photographs', 'value' => VehicleImage::where('type', VehicleImage::TYPE_INTERIOR)->count()],
                // The same rule as the public page: has_page is set AND the page content exists.
                ['label' => 'Manufacturer pages', 'value' => Manufacturer::where('has_page', true)->has('page')->count()],
                // 3D (Stage 7D): what the website shows, and what is waiting for the administrator.
                ['label' => '3D models available', 'value' => $models['available'], 'detail' => "of {$models['total']} vehicles"],
                ['label' => 'Models awaiting approval', 'value' => $workflow['awaiting']],
                ['label' => 'Models to optimise', 'value' => $workflow['toOptimize'], 'detail' => 'above the size threshold'],
                ['label' => 'Failed optimisations', 'value' => $workflow['failed']],
            ],
            'activities' => $activityLog->recent(),
        ]);
    }
}
