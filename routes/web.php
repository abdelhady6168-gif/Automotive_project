<?php

use App\Http\Controllers\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ManufacturerController as AdminManufacturerController;
use App\Http\Controllers\Admin\ManufacturerMilestoneController;
use App\Http\Controllers\Admin\VehicleController as AdminVehicleController;
use App\Http\Controllers\Admin\VehicleImageController;
use App\Http\Controllers\Auth\AdminLoginController;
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

/*
|--------------------------------------------------------------------------
| Admin Panel (/admin)
|--------------------------------------------------------------------------
|
| prefix('admin') puts every URL below under /admin; name('admin.') starts
| every route name with "admin.", e.g. admin.dashboard. There is no
| registration route: the only administrator is created by AdminUserSeeder.
|
*/

Route::prefix('admin')->name('admin.')->group(function () {
    // Only for visitors who are NOT signed in ("guest"); a signed-in
    // administrator opening /admin/login is sent to the dashboard instead.
    Route::middleware('guest')->group(function () {
        Route::get('/login', [AdminLoginController::class, 'create'])->name('login');
        Route::post('/login', [AdminLoginController::class, 'store'])->name('login.store');
    });

    // Everything else: "auth" sends guests to the login page, then "admin"
    // (EnsureUserIsAdmin) answers 403 to signed-in users who are not administrators.
    Route::middleware(['auth', 'admin'])->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::post('/logout', [AdminLoginController::class, 'destroy'])->name('logout');

        // Resource routes: one line creates the seven conventional CRUD routes
        // (index, create, store, show, edit, update, destroy), e.g.
        //   GET    /admin/categories                admin.categories.index
        //   POST   /admin/categories                admin.categories.store
        //   PUT    /admin/categories/{category}     admin.categories.update
        //   DELETE /admin/categories/{category}     admin.categories.destroy
        // {category} and {manufacturer} are slugs (route model binding).
        Route::resource('categories', AdminCategoryController::class);
        Route::resource('manufacturers', AdminManufacturerController::class);

        // Milestones are nested inside their manufacturer:
        //   /admin/manufacturers/{manufacturer}/milestones/{milestone}/edit
        // scoped() makes Laravel find the milestone THROUGH that manufacturer,
        // so another manufacturer's milestone can never be opened this way.
        // They are listed on the manufacturer's page, so there is no index/show.
        Route::resource('manufacturers.milestones', ManufacturerMilestoneController::class)
            ->except(['index', 'show'])
            ->scoped();

        // Vehicles: all seven CRUD routes (list and details from Stage 7C-1,
        // create/edit/delete from Stage 7C-2). {vehicle} is the slug.
        Route::resource('vehicles', AdminVehicleController::class);

        // A vehicle's photographs (Stage 7C-3), nested and scoped like the
        // milestones: /admin/vehicles/{vehicle}/images/{image}/edit.
        // They are listed on the vehicle's page, so there is no index/show.
        Route::resource('vehicles.images', VehicleImageController::class)
            ->except(['index', 'show'])
            ->scoped();
        // Move one photograph up or down within its type (exterior/interior).
        Route::patch('/vehicles/{vehicle}/images/{image}/move', [VehicleImageController::class, 'move'])
            ->scopeBindings()
            ->name('vehicles.images.move');
    });
});
