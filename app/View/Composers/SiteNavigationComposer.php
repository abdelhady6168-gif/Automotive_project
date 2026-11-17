<?php

namespace App\View\Composers;

use App\Models\Category;
use App\Models\Vehicle;
use Illuminate\View\View;

/**
 * Supplies the shared layout with the data its header and footer need.
 *
 * A View Composer runs automatically just before a view is rendered. It is
 * registered for the layout in AppServiceProvider, so every page gets the
 * navigation data without each controller having to load it, and Blade
 * templates never query the database themselves.
 */
class SiteNavigationComposer
{
    public function compose(View $view): void
    {
        $view->with([
            // The three collections, in curated order, for the Categories and Vehicles menus.
            'navigationCategories' => Category::query()
                ->orderBy('sort_order')
                ->get(['id', 'slug', 'name']),

            // Footer: "Collection / 33".
            'collectionSize' => Vehicle::count(),
        ]);
    }
}
