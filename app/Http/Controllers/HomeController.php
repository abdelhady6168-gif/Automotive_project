<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\Vehicle;
use Illuminate\View\View;

/**
 * The homepage (concept: src/pages/HomePage.tsx).
 *
 * A single-action ("invokable") controller: the route points straight at the
 * class. It only gathers data; all markup lives in resources/views/pages/home.
 *
 * The queries are simple enough to write here directly. VehicleService is for
 * the filtering rules shared by several pages, which the homepage doesn't need.
 */
class HomeController extends Controller
{
    public function __invoke(): View
    {
        // "03 / Eleven manufacturers": the numbered list, in curated order.
        $manufacturers = Manufacturer::query()->orderBy('sort_order')->get();

        $categories = Category::query()->orderBy('sort_order')->get();

        return view('pages.home', [
            // "02 / Three disciplines": one large card per collection, in curated order.
            'categories' => $categories,
            'manufacturers' => $manufacturers,
            // The section eyebrows follow the database, so they stay right when
            // the Admin Panel adds a category or manufacturer ("Three", "Eleven").
            'categoryCountWord' => $this->inWords($categories->count()),
            'manufacturerCountWord' => $this->inWords($manufacturers->count()),

            // "This exhibition brings together 33 vehicles from 11 manufacturers".
            'vehicleCount' => Vehicle::count(),
            'manufacturerCount' => $manufacturers->count(), // already loaded, no extra query
        ]);
    }

    /**
     * 3 -> "Three", 11 -> "Eleven"; numbers above twenty stay as digits.
     * (Laravel's Number::spell() would need PHP's intl extension, which this
     * server does not have.)
     */
    private function inWords(int $number): string
    {
        $words = ['Zero', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
            'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen', 'Twenty'];

        return $words[$number] ?? (string) $number;
    }
}
