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

// Vehicle pages. {vehicle} is a slug (route model binding). An unknown slug
// gets the concept's own "Unknown machine." page with status 404, through
// missing(), instead of the general "Road closed." page.
Route::get('/vehicles/{vehicle}', [VehicleController::class, 'show'])
    ->name('vehicles.show')
    ->missing(fn () => response()->view('pages.vehicle-not-found', [], 404));

// Manufacturer pages. {manufacturer} is a slug (route model binding); only
// manufacturers with page content are shown, the others get the 404 page.
Route::get('/manufacturers/{manufacturer}', [ManufacturerController::class, 'show'])->name('manufacturers.show');

// Search overlay data (JSON). Rate-limited to 60 requests per minute per visitor.
Route::get('/search', SearchController::class)
    ->middleware('throttle:60,1')
    ->name('search');
