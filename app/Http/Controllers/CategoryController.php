<?php

namespace App\Http\Controllers;

use App\Http\Requests\VehicleFilterRequest;
use App\Models\Category;
use App\Services\VehicleService;
use Illuminate\View\View;

/**
 * The three collection pages: /categories/luxury, /categories/sports,
 * /categories/pickup-trucks (concept: src/pages/CategoryPage.tsx).
 */
class CategoryController extends Controller
{
    /**
     * Laravel fills in all three parameters for us:
     *  - VehicleFilterRequest: the query string, already validated;
     *  - Category: "route model binding" turns the {category} slug in the URL
     *    into the matching row (or shows the 404 page if there is none);
     *  - VehicleService: created by Laravel's service container.
     */
    public function show(VehicleFilterRequest $request, Category $category, VehicleService $vehicleService): View|string
    {
        // The visitor's search/manufacturer/sort choices, locked to this category.
        $filters = $request->filters()->forCategory($category->slug);

        $view = view('pages.category', [
            'category' => $category,
            'filters' => $filters,
            'vehicles' => $vehicleService->filter($filters),
            'collectionSize' => $category->vehicles()->count(), // "… / 15 in collection"
            'manufacturers' => $vehicleService->manufacturersFor($category),
            ...$this->neighbours($category),
        ]);

        // Live filtering (resources/js/site/collection-filters.js) sends the header
        // X-Fragment. It then needs only the results part of the page, which is
        // marked with @fragment('vehicle-results') in the Blade view.
        return $view->fragmentIf($request->hasHeader('X-Fragment'), 'vehicle-results');
    }

    /**
     * Position and previous/next categories for the arrow navigation.
     * The ends wrap around, as in the concept: Luxury's "previous" is the last
     * category (Pickup Trucks) and Pickup Trucks' "next" is the first (Luxury).
     */
    private function neighbours(Category $category): array
    {
        $categories = Category::query()->orderBy('sort_order')->get();
        $count = $categories->count();
        $index = $categories->search(fn (Category $item) => $item->is($category)); // 0, 1 or 2

        return [
            'categoryNumber' => $index + 1,
            'categoryCount' => $count,
            'previousCategory' => $categories[($index - 1 + $count) % $count],
            'nextCategory' => $categories[($index + 1) % $count],
        ];
    }
}
