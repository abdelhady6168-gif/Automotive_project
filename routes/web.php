<?php

use App\Http\Controllers\CategoryController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ManufacturerController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\VehicleController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web routes
|--------------------------------------------------------------------------
|
| Every page has a named route, so views always link with route('name')
| instead of hard-coded URLs.
|
*/

// Homepage. HomeController is invokable, so the route names the class only.
Route::get('/', HomeController::class)->name('home');

// Collection pages. {category} is a slug; the Category model resolves it (route model binding).
Route::get('/categories/{category}', [CategoryController::class, 'show'])->name('categories.show');

// The complete archive, filterable through the query string: /vehicles?q=&category=&maker=&sort=
Route::get('/vehicles', [VehicleController::class, 'index'])->name('vehicles.index');

// Manufacturer pages. {manufacturer} is a slug (route model binding); only
// manufacturers with page content are shown, the others get the 404 page.
Route::get('/manufacturers/{manufacturer}', [ManufacturerController::class, 'show'])->name('manufacturers.show');

// Search overlay data (JSON). Rate-limited to 60 requests per minute per visitor.
Route::get('/search', SearchController::class)
    ->middleware('throttle:60,1')
    ->name('search');

/*
| Pages built in later stages.
|
| The final URLs and names are registered now so the navigation can link to
| them. Until each page is built it shows the branded 404 page ("Road closed.").
| Each stage replaces the closure with its real controller action, keeping
| the same URL and name.
*/
Route::get('/vehicles/{vehicle}', fn () => abort(404))->name('vehicles.show');           // later stage
