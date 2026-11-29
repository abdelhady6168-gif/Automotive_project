<?php

use App\Http\Controllers\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\ManufacturerController as AdminManufacturerController;
use App\Http\Controllers\Admin\ManufacturerMilestoneController;
use App\Http\Controllers\Admin\VehicleController as AdminVehicleController;
use App\Http\Controllers\Admin\VehicleImageController;
use App\Http\Controllers\Admin\VehicleModelController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\UserLoginController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ManufacturerController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\VehicleController;
use App\Models\Vehicle;
use Illuminate\Http\Request;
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

// Accounts: sign up, sign in and sign out. /login is the ONLY sign-in, for
// administrators and website users alike (UserLoginController sends each to
// the right place). New accounts are always normal users (RegisterController),
// and every /admin route still requires an administrator ("admin" middleware).
Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:10,1')->name('register.store');
    Route::get('/login', [UserLoginController::class, 'create'])->name('login');
    Route::post('/login', [UserLoginController::class, 'store'])->name('login.store');
});
Route::post('/logout', [UserLoginController::class, 'destroy'])->middleware('auth')->name('logout');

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

// The former admin sign-in address: old bookmarks are sent to /login, and it
// no longer accepts sign-in attempts (an explicit 404, not "405 method not allowed").
Route::get('/admin/login', fn () => redirect()->route('login'));
Route::post('/admin/login', fn () => abort(404));

Route::prefix('admin')->name('admin.')->group(function () {
    // "auth" sends guests to /login, then "admin" (EnsureUserIsAdmin)
    // answers 403 to signed-in users who are not administrators.
    Route::middleware(['auth', 'admin'])->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');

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

        // 3D models (Stage 7D): one page per vehicle. {model} is always looked
        // up through the vehicle (scopeBindings), so a model of another
        // vehicle can never be changed through a manipulated address.
        Route::prefix('models')->name('models.')->controller(VehicleModelController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/{vehicle}', 'show')->name('show');
            Route::get('/{vehicle}/status', 'status')->name('status');
            Route::put('/{vehicle}/framing', 'updateFraming')->name('framing');
            Route::put('/{vehicle}/lighting', 'updateLighting')->name('lighting');
            Route::post('/{vehicle}/register', 'register')->name('register');
            Route::post('/{vehicle}/upload', 'upload')->name('upload');
            Route::post('/{vehicle}/rollback', 'rollBack')->name('rollback');
            Route::post('/{vehicle}/unpublish', 'unpublish')->name('unpublish');
            // Cancel an optimisation that is still waiting in the queue. The
            // controller checks the run belongs to this vehicle.
            Route::post('/{vehicle}/runs/{optimization}/cancel', 'cancel')->name('cancel');

            Route::scopeBindings()->group(function () {
                Route::post('/{vehicle}/files/{model}/optimize', 'optimize')->name('optimize');
                // Measures the file (Node.js), so only on request and at most 10 times a
                // minute. The counter has its own name: without it, Laravel would share
                // one counter with /search. A reload or "back" without the form's data
                // only returns to the page (keeping the messages of a refused form).
                Route::post('/{vehicle}/files/{model}/check-size', 'checkSize')->middleware('throttle:10,1,check-size')->name('check-size');
                Route::get('/{vehicle}/files/{model}/check-size', function (Request $request, Vehicle $vehicle) {
                    $request->session()->reflash();

                    return redirect()->route('admin.models.show', $vehicle);
                })->name('check-size.back');
                Route::post('/{vehicle}/files/{model}/approve', 'approve')->name('approve');
                Route::post('/{vehicle}/files/{model}/reject', 'reject')->name('reject');
                Route::post('/{vehicle}/files/{model}/publish', 'publish')->name('publish');
                Route::delete('/{vehicle}/files/{model}', 'destroy')->name('destroy');
            });
        });
    });
});
