# Automotive — Project Study Guide

A guide to **this** Laravel project: what every important file does, how the
files talk to each other, and how the whole application works. Everything
below was written from the actual source code (Laravel 12, PHP 8.2, SQLite,
Blade + Tailwind CSS 4, plain Three.js 0.187, Vite 7).

> **No React.** The original design was a Figma Make / React concept. This
> project re-creates it with **Laravel + Blade + plain JavaScript**. The 3D
> parts were *ported* from React Three Fiber / drei into plain Three.js
> modules (`resources/js/three/`). There are no React components in the project.

---

## Contents

1. [Project structure](#1-project-structure)
   - [Routes](#11-routes) · [Controllers](#12-controllers) · [Form requests](#13-form-requests-validation) · [Models](#14-models) · [Services](#15-services) · [Other app classes](#16-other-classes-in-app) · [Middleware](#17-middleware) · [Configuration](#18-configuration) · [Views](#19-views) · [Database](#110-database) · [Frontend](#111-frontend) · [Server-side Node scripts](#112-server-side-nodejs-scripts) · [Testing](#113-testing) · [Generated / dependency folders](#114-generated-files-and-dependencies)
2. [How everything communicates (7 flows)](#2-how-everything-communicates)
3. [Laravel concepts explained with this project](#3-laravel-concepts-explained-with-this-project)
4. [Presentation preparation](#4-presentation-preparation)
   - A. Architecture overview · B. File table · C. Request diagram · D. 20 files to know · E. Teacher questions

---

## 1. Project structure

```
automotive_project/
├── app/
│   ├── DTOs/VehicleFilters.php          search/filter values as one object
│   ├── Enums/                           VehicleSort, VehicleTone
│   ├── Http/
│   │   ├── Controllers/                 public pages, Admin/, Auth/
│   │   ├── Middleware/EnsureUserIsAdmin.php
│   │   └── Requests/                    validation (Form Requests)
│   ├── Jobs/OptimizeVehicleModel.php    background 3D optimisation
│   ├── Models/                          12 Eloquent models
│   ├── Providers/AppServiceProvider.php
│   ├── Services/                        business logic (+ Services/Models/ for 3D)
│   └── View/Composers/SiteNavigationComposer.php
├── bootstrap/app.php                    middleware aliases & redirects
├── config/                              admin.php, site_media.php, vehicle_3d.php (+ Laravel defaults)
├── database/                            migrations, seeders (+ seeders/data), factories
├── public/                              index.php, images/, models/, uploads/ (git-ignored), vendor/draco, build/
├── resources/
│   ├── css/                             app.css (public) / admin.css (Admin Panel)
│   ├── js/                              app.js, admin.js, site/, admin/, three/
│   └── views/                           Blade templates
├── routes/web.php                       every URL of the site
├── scripts/gltf/                        Node.js tools run by Laravel (3D validation/optimisation)
├── tests/                               PHPUnit tests (Feature, Unit, Support)
└── docs/                                this guide + the Jesko model notes
```

### 1.1 Routes

| File | Used? | What it does |
|---|---|---|
| `routes/web.php` | **Yes – every page** | All URLs. Public pages, account pages, and the whole Admin Panel. |
| `routes/console.php` | Default only | Laravel's sample `inspire` Artisan command. Not part of the application. |

`routes/web.php` has four parts:

1. **Public pages** (no login needed)

   | Method & URL | Route name | Controller |
   |---|---|---|
   | `GET /` | `home` | `HomeController` (invokable) |
   | `GET /categories/{category}` | `categories.show` | `CategoryController@show` |
   | `GET /vehicles` | `vehicles.index` | `VehicleController@index` |
   | `GET /vehicles/{vehicle}` | `vehicles.show` | `VehicleController@show` (+ `missing()` → "Unknown machine." 404 page) |
   | `GET /manufacturers/{manufacturer}` | `manufacturers.show` | `ManufacturerController@show` |
   | `GET /search` | `search` | `SearchController` (JSON, `throttle:60,1`) |

2. **Accounts (one sign-in for everyone)**
   - `guest` group: `GET/POST /register` (`register`, `register.store`, throttle 10/min), `GET/POST /login` (`login`, `login.store`) – administrators and website users sign in here
   - `POST /logout` (`logout`, `auth` middleware) – for everyone

3. **Former admin sign-in address** – `GET /admin/login` only redirects to `/login` (old bookmarks); `POST /admin/login` answers 404. Neither signs anyone in.

4. **Admin Panel** – `prefix('admin')->name('admin.')`, `middleware(['auth', 'admin'])`:
   - `GET /admin` (dashboard)
   - `Route::resource('categories')`, `Route::resource('manufacturers')`
   - `Route::resource('manufacturers.milestones')->except(['index','show'])->scoped()` (nested)
   - `Route::resource('vehicles')`
   - `Route::resource('vehicles.images')->except(['index','show'])->scoped()` + `PATCH …/images/{image}/move`
   - **3D models** group `admin/models` (`admin.models.*`): `index`, `show`, `status`, `framing`, `lighting`, `register`, `upload`, `rollback`, `unpublish`, `runs/{optimization}/cancel`, and with `scopeBindings()`: `files/{model}/optimize|approve|reject|publish` and `DELETE files/{model}`.

Route parameters such as `{vehicle}` use **route model binding**: Laravel finds the
`Vehicle` whose **slug** matches (because `Vehicle::getRouteKeyName()` returns `'slug'`).

### 1.2 Controllers

`app/Http/Controllers/Controller.php` is Laravel's empty base class; every controller extends it.

#### Public website

| Controller | Pages | Important functions | Talks to |
|---|---|---|---|
| **HomeController** | `/` | `__invoke()` loads manufacturers and categories in curated order and returns `pages.home`. `inWords()` turns counts into words ("Eleven manufacturers"). | `Manufacturer`, `Category`, view `pages/home` |
| **CategoryController** | `/categories/{category}` | `show()` turns the query string into `VehicleFilters`, gets vehicles with `VehicleService::filter()`, the manufacturer dropdown with `manufacturersFor()`, and the previous/next collection with `neighbours()`. Returns just the archive fragment when the page's filter script asks for it. | `VehicleFilterRequest`, `VehicleService`, `Category`, view `pages/category` |
| **VehicleController** | `/vehicles`, `/vehicles/{vehicle}` | `index()` = the filterable directory (same pattern as categories). `show()` = one vehicle page: eager-loads relations, **splits the photographs** (1st exterior → hero, 2nd–3rd → design, rest → gallery; 1st interior → interior section, rest → interior gallery), gets related vehicles (`VehicleService::relatedTo`) and the 3D studio data (`Vehicle3DService::studioFor`). If `has_3d_experience` is true it calls the private `experience()` instead, which renders the Jesko page with `Vehicle3DService::experienceFor()` and the `vehicle_experiences` content. | `Vehicle`, `VehicleService`, `Vehicle3DService`, `VehicleTone`, views `pages/vehicle`, `pages/jesko` |
| **ManufacturerController** | `/manufacturers/{manufacturer}` | `show()` returns 404 unless `has_page` is on **and** page content exists; loads `page`, `milestones` (timeline) and the manufacturer's vehicles via `VehicleService::filter()`. | `Manufacturer`, `ManufacturerPage`, `VehicleService`, view `pages/manufacturer` |
| **SearchController** | `GET /search?q=` (JSON) | `__invoke()` returns up to eight matches for the search overlay, using `VehicleService::quickSearch()`. | `SearchRequest`, `VehicleService`, `resources/js/site/search.js` |

#### Accounts (`Auth/`)

| Controller | Pages | Important functions | Talks to |
|---|---|---|---|
| **RegisterController** | `/register` | `create()` form. `store()`: builds a `User` from **only** name/email/password, sets `is_admin = false`, saves (password hashed by the model), `Auth::login()`, session regenerate, redirect home. | `RegisterRequest`, `User`, `Auth`, view `auth/register` |
| **UserLoginController** | `/login`, `/logout` | **The one sign-in for everyone.** `create()` form. `store()`: rate limit (5 tries/min per email+IP), finds the account's stored email **whatever its letter case**, `Auth::attempt()`, session regenerate; administrators → activity log "signed in" + `intended(admin.dashboard)`, everyone else → home. `destroy()`: administrators → log "signed out"; then `Auth::logout()`, invalidate session, home. Signing in gives no Admin Panel rights by itself. | `AdminLoginRequest` (email/password rules), `User`, `Auth`, `RateLimiter`, `ActivityLog`, view `auth/login` |

#### Admin Panel (`Admin/`)

| Controller | Feature | Important functions | Talks to |
|---|---|---|---|
| **DashboardController** | `/admin` | `__invoke()` counts vehicles, manufacturers, categories, photographs, interior photos, manufacturer pages, 3D availability (`Vehicle3DService::modelCounts`), model workflow figures (`ModelLibrary::dashboardCounts`) and lists recent activity (`ActivityLog::recent`). | models, `Vehicle3DService`, `ModelLibrary`, `ActivityLog`, view `admin/dashboard` |
| **CategoryController** | Categories CRUD | `index` (with vehicle counts), `create`/`store`, `show` (category + its vehicles), `edit`/`update`, `destroy` (**refused while vehicles belong to it**). Every change → `ActivityLog::record`. | `CategoryRequest`, `Category`, `ActivityLog`, views `admin/categories/*` |
| **ManufacturerController** | Manufacturers CRUD | Same seven actions; `index` with vehicle/milestone counts; `show` lists vehicles + milestones; `destroy` refused while vehicles exist (milestones and page content are removed by the database cascade). | `ManufacturerRequest`, `Manufacturer`, `ActivityLog`, views `admin/manufacturers/*` |
| **ManufacturerMilestoneController** | Timeline milestones (nested under a manufacturer) | `create`/`store`, `edit`/`update`, `destroy`; `renumberByYear()` keeps the timeline in year order inside a DB transaction; `label()` for the log. | `ManufacturerMilestoneRequest`, `ManufacturerMilestone`, `ActivityLog`, views `admin/milestones/*` |
| **VehicleController** | Vehicles CRUD | `index()` reuses the public filters (`VehicleService::filteredQuery`) with pagination (15/page) and 3D status; `show()` all fields + photographs; `create`/`store`, `edit`/`update` (via `fillFromRequest()`, which uses `associate()` for manufacturer/category); `destroy()` refuses the Jesko, deletes in a transaction, then removes **uploaded** photo files and **managed** model files. | `VehicleRequest`, `VehicleFilterRequest`, `Vehicle`, `VehicleService`, `Vehicle3DService`, `VehicleImageStorage`, `ModelFiles`, `ActivityLog`, views `admin/vehicles/*` |
| **VehicleImageController** | Photographs (nested under a vehicle) | `create`/`store` (upload via `VehicleImageStorage::store`, add at the end of its type), `edit`/`update` (edit credits, optionally replace the file – the old *uploaded* file is deleted only after the new one is saved), `destroy` (+ `renumber()`), `move()` up/down; `suggestions()` fills the source/licence dropdowns. | `VehicleImageRequest`, `VehicleImage`, `VehicleImageStorage`, `ActivityLog`, views `admin/vehicle-images/*` |
| **VehicleModelController** | 3D model management | `index` (overview of 33 vehicles via `ModelOverview`), `show` (one vehicle's models, preview, history, framing, lighting), `status` (JSON polled while optimising), `register`, `upload`, `optimize`, `cancel`, `approve` (requires `previewed=1`), `reject`, `publish`, `rollBack`, `unpublish`, `destroy`, `updateFraming`, `updateLighting`. It only handles HTTP; **all rules live in `ModelLibrary`**. | `ModelLibrary`, `ModelOverview`, `ModelFiles`, `Vehicle3DService`, requests `UploadModelRequest`/`OptimizeModelRequest`/`FramingRequest`, `ActivityLog`, views `admin/models/*` |

### 1.3 Form requests (validation)

A Form Request is a class that validates input **before** the controller method runs.
If validation fails Laravel redirects back with errors and the old input.

| Request | Used by | Checks |
|---|---|---|
| `AdminLoginRequest` | both login controllers | email (valid, max 255), password, `remember` boolean |
| `Auth/RegisterRequest` | `RegisterController@store` | trims name / lower-cases email (`prepareForValidation`); all required; `email:rfc`; **unique email**; password `confirmed`, `Password::min(8)->mixedCase()->numbers()`. No role field exists. |
| `SearchRequest` | `SearchController` | the `q` search term |
| `VehicleFilterRequest` | public directory, category page, admin vehicle list | `q`, `category`, `maker`, `sort` → `filters()` returns a `VehicleFilters` DTO |
| `Admin/CategoryRequest` | categories | required texts, unique slug (auto from the name), allowed hero images, `title_style` in serif/condensed |
| `Admin/ManufacturerRequest` | manufacturers | unique name & slug; page can only be published when page content exists; founded year/founder/city required while published |
| `Admin/ManufacturerMilestoneRequest` | milestones | year 1800–next year, title, description |
| `Admin/VehicleRequest` | vehicles | 20 fields; manufacturer/category must exist; tone must be a `VehicleTone`; power text must match `power_hp`; slug generated & unique on create, locked afterwards |
| `Admin/VehicleImageRequest` | photographs | real image content (JPEG/PNG/WebP), ≤ 5 MB, ≥ 1200 px wide, all credits, valid source URL |
| `Admin/UploadModelRequest` | 3D upload | `.glb`, size limit, `ModelInspector::quickCheck()` reads the GLB header |
| `Admin/OptimizeModelRequest` | 3D optimisation | profile, texture size, geometry %, compression |
| `Admin/FramingRequest` | 3D framing | preset + optional overrides with ranges |

### 1.4 Models

Every model extends Eloquent's `Model` (User extends `Authenticatable`). Each maps to one table.

| Model | Table | Represents | Relationships | Used by |
|---|---|---|---|---|
| **User** | `users` | an account (administrator or website user) | – | auth controllers, `ActivityLog`, `AdminUserSeeder`. `is_admin` is **not fillable**; `password` has the `hashed` cast. |
| **Category** | `categories` | a collection (Luxury, Sports, Pickup Trucks) | `vehicles()` HasMany | Home, Category page, nav composer, admin |
| **Manufacturer** | `manufacturers` | a brand | `vehicles()` HasMany, `page()` HasOne `ManufacturerPage`, `milestones()` HasMany | Home, Manufacturer page, admin |
| **ManufacturerMilestone** | `manufacturer_milestones` | one timeline entry | `manufacturer()` BelongsTo | manufacturer page timeline, admin milestones |
| **ManufacturerPage** | `manufacturer_pages` | the long-form page content (Porsche) | `manufacturer()` BelongsTo, `returnCategory()` BelongsTo Category | `ManufacturerController` (seeded; not editable in the Admin Panel) |
| **Vehicle** | `vehicles` | one car (33 rows) | `manufacturer()`, `category()` BelongsTo; `images()`, `exteriorImages()`, `interiorImages()` HasMany; `experience()` HasOne; `threeDSettings()` HasOne; `models()` HasMany. `fullName()`. Route key = slug. | almost everything |
| **VehicleImage** | `vehicle_images` | one photograph with credits | `vehicle()` BelongsTo; `url()` | vehicle pages, admin photographs |
| **VehicleExperience** | `vehicle_experiences` | the Jesko page's editorial content (JSON columns: scenes, specifications, related…) | `vehicle()` BelongsTo | `VehicleController::experience()`, `Vehicle3DService::experienceFor()` |
| **Vehicle3DSetting** | `vehicle_3d_settings` | a vehicle's studio framing, reflection brightness, published/previous model | `vehicle()`, `publishedModel()`, `previousModel()` BelongsTo | `Vehicle3DService`, `ModelLibrary`, admin 3D pages |
| **VehicleModel** | `vehicle_models` | one 3D file (original or optimised copy) | `vehicle()`, `parent()` BelongsTo; `optimizedVersions()`, `optimizations()` HasMany; `url()`, `statusLabel()`… | 3D services and admin pages |
| **ModelOptimization** | `model_optimizations` | one optimisation run (history) | `sourceModel()`, `resultModel()`, `user()` BelongsTo | `ModelLibrary`, job, admin history |
| **AdminActivity** | `admin_activities` | one "recent activity" line | `user()` BelongsTo | `ActivityLog` service, dashboard |

### 1.5 Services

**Why services?** Controllers should only deal with HTTP (read the request, choose a
view, redirect). Logic that is *reused* or *complex* lives in a service class so
it is written once and can be tested on its own. Laravel's **service container**
creates them automatically when a controller method asks for one in its
parameters (dependency injection).

| Service | Responsibility | Used by |
|---|---|---|
| `VehicleService` | All vehicle **queries**: `filter()` / `filteredQuery()` (search, category, manufacturer, sort – identical rules on public and admin lists), `quickSearch()` (search overlay), `relatedTo()` (same manufacturer first, then category), `manufacturersFor()` (filter dropdown). | Category, Vehicle, Manufacturer, Search controllers, admin vehicle list |
| `VehicleImageStorage` | Where photograph **files** go: `store()` saves an upload to `public/uploads/vehicles/{slug}/` under a random name; `isUploaded()`; `delete()` deletes **only** uploaded files – never the committed project photos in `public/images`. | VehicleImageController, admin VehicleController |
| `ActivityLog` | `record($action, $type, $label, $url)` writes an `AdminActivity` for the signed-in user; `recent()` for the dashboard. | all admin controllers, UserLoginController (administrators' sign-in/out) |
| `Vehicle3DService` | The **only** place the public pages get 3D data from: `studioFor()` (shared studio: framing, published model URL, reflection brightness, 8 captions via `scenesFor()`), `framing()` (preset + overrides), `experienceFor()` (Jesko: published model or the config fallback file), `statusFor()` / `modelCounts()` (admin). | VehicleController, admin dashboard/vehicles/models |
| `Models/ModelFiles` | 3D **files**: list registrable files in `public/models`, store uploads/optimised copies in `public/uploads/models/…`, build paths, delete **only** managed files. | ModelLibrary, VehicleModelController, admin VehicleController |
| `Models/ModelInspector` | Validates a GLB: `quickCheck()` (PHP header check) and `inspect()` (runs `scripts/gltf/inspect.mjs`: Khronos glTF validator + counts). | ModelLibrary, UploadModelRequest |
| `Models/ModelLibrary` | The 3D **workflow rules**: register, upload, validate, the **60 MB automatic optimisation rule**, queue/run/cancel optimisations, approve, reject, publish (approved + file unchanged), roll back, unpublish, safe delete, dashboard counts. | VehicleModelController, OptimizeVehicleModel job, dashboard |
| `Models/ModelOverview` | Read-only plain-language status for a vehicle (Published / Needs review / Processing / Failed / Not added + next step). | VehicleModelController |
| `Models/NodeScript` | Runs a `scripts/gltf/*.mjs` file with Node.js (Laravel `Process`), adding Windows variables Node needs. | ModelInspector, ModelLibrary, VehicleModelAnalyzer |
| `Models/VehicleModelAnalyzer` | **Report only**: measures a GLB with `scripts/gltf/analyze.mjs` and checks that the report is complete (see 1.12). Changes nothing. | `models:analyze` command, ModelSizeCheck |
| `Models/ModelSizeCheck` | The Admin Panel's **Check size**: measures one model file now (SHA-256 checked before, during and after) and returns suggestions. Saves nothing. | VehicleModelController |
| `Models/CalibrationAdvisor` | Pure calculation of the suggestions (scale, position Y, camera distance) from a report. | ModelSizeCheck |

### 1.6 Other classes in `app/`

| Class | Purpose |
|---|---|
| `DTOs/VehicleFilters` | A small object holding search term, category, manufacturer and sort (`fromArray()`, getters, `isCustomised()`), passed from requests to `VehicleService`. |
| `Enums/VehicleSort` | The three sort orders (collection, manufacturer, power) with labels. |
| `Enums/VehicleTone` | Six visual tones (luxury, precision, hypercar, muscle, track, utility) → CSS classes and labels for vehicle pages. |
| `Jobs/OptimizeVehicleModel` | A **queued job**: `handle()` calls `ModelLibrary::runOptimization()` if the run is still queued; `failed()` marks it failed. Runs in the queue worker. |
| `View/Composers/SiteNavigationComposer` | Gives the public layout `navigationCategories` (menus) and `collectionSize` (footer) on every page, so templates never query the database. |
| `Providers/AppServiceProvider` | `boot()` registers that composer for `components.layouts.app`. |

### 1.7 Middleware

Middleware runs **before** a controller, and can stop a request.

| Middleware | Where defined | What it checks |
|---|---|---|
| `admin` → `App\Http\Middleware\EnsureUserIsAdmin` | alias in `bootstrap/app.php` | `abort_unless($request->user()?->is_admin, 403)` – signed-in non-administrators get **403**. Given priority before route model binding, so non-admins never trigger a database lookup. |
| `auth` (Laravel) | `bootstrap/app.php`: `redirectGuestsTo(login)` | visitors who are not signed in are sent to the sign-in page (`/login`) |
| `guest` (Laravel) | `redirectUsersTo(...)` | signed-in users opening a sign-in/sign-up page: administrators → dashboard, website users → home |
| `throttle` (Laravel) | on `/search` (60/min) and `POST /register` (10/min) | rate limiting |
| `web` group (Laravel) | automatic | sessions, cookies, **CSRF protection** on every POST/PUT/PATCH/DELETE form |

### 1.8 Configuration

| File | Purpose |
|---|---|
| `config/admin.php` | the administrator's name/email/password from `.env` (`ADMIN_*`), used only by `AdminUserSeeder` |
| `config/site_media.php` | credits for the site's background photographs (homepage, categories…) |
| `config/vehicle_3d.php` | framing **presets** (coupe, low_car, sedan, suv, pickup), the Jesko **fallback** model, model settings (upload limit, **60 MB threshold**, timeouts, supported glTF extensions) and the three optimisation **profiles** |
| `config/filesystems.php` | adds the `uploads` disk (`public/uploads`) used by photo and model uploads |
| Others | Laravel defaults (app, auth, cache, database = SQLite, queue = database, session…) |

### 1.9 Views

All views are **Blade** templates in `resources/views`. `x-…` tags are **Blade components** in `resources/views/components`.

**Layouts and shared components**
- `components/layouts/app.blade.php` – public page shell (header, footer, search & compare dialogs, `app.css` + `app.js`).
- `components/layouts/admin.blade.php` – Admin Panel shell (sidebar, flash messages, `admin.css` + `admin.js`); also used without the sidebar for the sign-in/sign-up pages.
- `components/site/` – `header` (nav, search, **account menu**), `nav-dropdown`, `mobile-nav-group`, `footer`, `search-overlay`, `compare-modal`, `wordmark`, `account-menu` + `helmet-icon`.
- `components/` – `icon` (SVG icon set), `vehicle-card`, `vehicle-image-figure` (photo with credit), `vehicle-photography-notice`, `section-title`, `reveal`.
- `components/admin/` – `sidebar`, `page-header`, `flash`, `field`, `text-input`.
- `errors/403`, `errors/404` – themed error pages.

**Authentication** – `auth/login` (the one sign-in page, administrators included), `auth/register` (website accounts).

**Public pages**
- Home: `pages/home` + `home/{hero, introduction, collections, featured-experience, manufacturers, about, closing}`.
- Category: `pages/category` + `category/{hero, collection}`.
- Directory: `pages/vehicle-directory` + `vehicle-directory/{intro, archive}`.
- **Vehicle page**: `pages/vehicle` + `vehicle/{hero, studio, idea, design, specifications, interior, exterior-gallery, interior-gallery, related}`; `pages/vehicle-not-found`.
- **Jesko**: `pages/jesko` + `jesko/{hero, experience, brief, specifications, interior, photography, related}`.
- **Manufacturer**: `pages/manufacturer` + `manufacturer/{hero, origin, philosophy, timeline, collection}`.

**Admin Panel**
- Dashboard: `admin/dashboard`.
- Categories / Manufacturers: `index`, `show`, `create`, `edit`, shared `form`, `delete-form`.
- Milestones: `admin/milestones/{create, edit, form}`.
- **Vehicles**: `admin/vehicles/{index, show, create, edit, form, delete-form}`.
- **Photographs**: `admin/vehicle-images/{create, edit, form}` (listed inside `admin/vehicles/show`).
- **3D models**: `admin/models/index` (overview) and `show` (one vehicle), built from `status-banner`, `model-card`, `viewer`, `add-model`, `optimize-form`, `live` (publishing & rollback), `framing-form`, `lighting-form`, `history`.
- `admin/pagination` – page links.

### 1.10 Database

**Migrations** (`database/migrations`, run in filename order):

| Migration | Creates / changes |
|---|---|
| `0001_01_01_000000…000002` | Laravel defaults: `users`, `password_reset_tokens`, `sessions`, `cache`, `jobs`, `failed_jobs` |
| `2026_11_10_000001` | `categories` |
| `2026_11_10_000002` | `manufacturers` |
| `2026_11_10_000003` | `manufacturer_milestones` (FK manufacturer, cascade) |
| `2026_11_10_000004` | `vehicles` (FK manufacturer & category, **restrict**) |
| `2026_11_10_000005` | `vehicle_images` (FK vehicle, cascade) |
| `2026_11_21_000001` | `manufacturer_pages` (FK manufacturer cascade, return category nullOnDelete) |
| `2026_11_23_000001` | `vehicle_experiences` (FK vehicle, cascade) |
| `2026_11_24_000001` | adds `is_admin` to `users` (default false) |
| `2026_11_24_000002` | `admin_activities` |
| `2026_11_25_000001` | `vehicle_models` (FK vehicle cascade, parent cascade, approved_by nullOnDelete) |
| `2026_11_25_000002` | `model_optimizations` |
| `2026_11_25_000003` | `vehicle_3d_settings` (+ copies the 32 framing presets) |
| `2026_11_26_000001` | adds `reflection_brightness` to `vehicle_3d_settings` |

**Seeders** – `DatabaseSeeder` runs, in order: `CategorySeeder`, `ManufacturerSeeder`,
`ManufacturerPageSeeder`, `VehicleSeeder`, `VehicleExperienceSeeder`,
`Vehicle3DSettingsSeeder`, `AdminUserSeeder`. The content lives in plain PHP arrays in
`database/seeders/data/*.php` (categories, manufacturers, manufacturer pages, 33 vehicles
with photo credits, the Jesko experience, framing presets). `AdminUserSeeder` creates the
administrator from `.env` and is the **only** code that sets `is_admin = true`.

**Factories** – `UserFactory` (Laravel default), used by tests to create users.

**Relationship map**

```
Category 1───* Vehicle *───1 Manufacturer 1───* ManufacturerMilestone
                 │                 └──1 ManufacturerPage
                 ├──* VehicleImage
                 ├──1 VehicleExperience            (only the Jesko)
                 ├──1 Vehicle3DSetting ──> published / previous VehicleModel
                 └──* VehicleModel 1───* ModelOptimization
User 1───* AdminActivity
```

*Restrict* on vehicles → categories/manufacturers is why they cannot be deleted while
they still have vehicles; *cascade* is why deleting a vehicle removes its photos,
experience, settings and models.

### 1.11 Frontend

Built by **Vite** (`vite.config.js`) from two entry pairs:

| Entry | Loaded by | Contains |
|---|---|---|
| `resources/css/app.css` + `resources/js/app.js` | public layout | the website |
| `resources/css/admin.css` + `resources/js/admin.js` | admin layout | the Admin Panel |

**CSS** (Tailwind CSS 4)
- `app.css` – imports Tailwind, `fonts.css`, `base.css`, `components.css`; `@theme` defines colours and fonts (`bg-charcoal`, `text-red`, `font-display`…).
- `fonts.css` (self-hosted fonts), `base.css` (page basics), `components.css` (`.nav-link`, `.icon-button`, account menu, reveal…).
- `admin.css` – Admin Panel styles (`.admin-field`, `.admin-button`, `.admin-table`, badges, steps, preview…).

**Public JavaScript** (`resources/js/site/`, started from `app.js`)
- `dialogs.js` – mobile menu, search and compare overlays (native `<dialog>`).
- `search.js` – live search: calls `GET /search` and shows results.
- `collection-filters.js` – live filtering on category and directory pages.
- `reveal.js` – fade-in on scroll; `scroll-progress.js` – progress through tall sections.
- `image-fallback.js` – "Source image unavailable" box for failed photos.
- `account-menu.js` – the helmet menu (open/close, Escape, click outside).
- `vehicle-studio.js` – the 8-scene 3D sections: captions + progress bar, and **lazy-loads Three.js** (`import()`) only when the section is near the screen.
- `bootstrap.js` – Laravel's default axios setup.

**Three.js** (`resources/js/three/`, loaded on demand) – ports of the concept's React Three Fiber / drei code:
- `studio-canvas.js` – renderer + animation loop (the `<Canvas>` equivalent).
- `studio-room.js` – background, fog, lights, plinth, red ring, side walls.
- `reflector-floor.js`, `contact-shadows.js` – reflective floor and soft shadows (ports of drei).
- `studio-environment.js` – reflection environment from light panels (port of drei `Environment`/`Lightformer`).
- `model-loader.js` – `GLTFLoader` with **Meshopt and Draco** decoders, centring, disposal.
- `vehicle-studio-scene.js` – the shared studio: camera path, model placement, side-wall fade, per-vehicle reflection brightness.
- `jesko-experience.js` – the Jesko's dedicated experience (its own camera path, materials, lighting).

**Admin JavaScript** (`resources/js/admin/`) – `confirm.js` (delete confirmations), `image-preview.js` (photo preview before upload), `model-page.js` (3D page: preview, approve gating, polling, profiles, lighting slider), `model-viewer.js` (Three.js preview with OrbitControls, loaded on demand).

**Static assets** – `public/images` (committed photographs), `public/models` (GLB files, e.g. the Jesko), `public/uploads` (admin uploads, git-ignored), `public/vendor/draco` (Draco decoder), `public/fonts`, `public/build` (Vite output).

### 1.12 Server-side Node.js scripts

`scripts/gltf/` runs **on the server**, started by Laravel (`NodeScript`), never in the browser:
`io.mjs` (shared glTF Transform setup), `inspect.mjs` (validate + count → JSON),
`optimize.mjs` (write an optimised **copy**: texture resize, geometry simplify, Meshopt/Draco),
`analyze.mjs` (measure a model → JSON, report only).

**Measuring a model** – `php artisan models:analyze public/models/example.glb` prints a summary and
the complete JSON report. It is read-only: it changes no file, database row or setting, and nothing
on the website uses it. Exit code 0 = measured (warnings included), 1 = could not be measured.

- **Reported**: X/Y/Z dimensions, centre and lowest point (relative to the file's own origin), longest
  axis and ties, node/mesh/vertex/triangle counts, possible outliers, warnings and confidence.
- **Measured**: every drawn vertex of the default scene, at the default morph weights, in the skeleton's
  rest pose and for every GPU instance. Animations are not played.
- **Unknown on purpose**: units and which way the vehicle faces; neither can be read from geometry.
- **Confidence** (`high`, `medium`, `low`): how far the overall dimensions can be taken as they are.
  Skins, morph targets, animations and instancing are notes (`info`) that do not lower it.
- **Not the website's placement**: `centreOnGround()` uses Three.js' default box, which can be larger
  (rotated meshes, unused vertices, morph targets, the minimum/maximum stated in the file), so the website may stand a
  model on a lower level than the reported lowest point.

**Check size** (Admin Panel, 3D models) – a button on each valid model shows Current / Suggested / Why
above the framing form. It is suggestion-only: the administrator types a value into the form and saves.

- **Scale** = target length of the vehicle's preset (`calibration.display_lengths` in
  `config/vehicle_3d.php`) ÷ length measured in the file. Targets are studio units, a visual choice, not
  real-world sizes. The saved scale is never used in the calculation; a suggestion **replaces** it
  (framing has one scale: `override ?? preset`), it is never multiplied with it.
- **Position Y** = the plinth's top (0.21), approximate. **Camera distance** = the preset's, if the camera
  path stays clear of the model.
- **Withheld, with the reason**: low confidence, uncertain length, unusual proportions, Rotation X/Z, a
  scale outside the form's limits (never clamped), a changed file. The front is never guessed.
- **Protected**: POST, administrators only (not the read-only demo account), 10 per minute, only for a
  model of that vehicle, not for the Jesko. Nothing is stored in the database or session.

### 1.13 Testing

- **Where**: `tests/Feature` (whole requests through Laravel), `tests/Feature/Admin` (Admin Panel), `tests/Unit` (`VehicleFiltersTest`), helpers in `tests/Support` (`TestImages`, `ModelTestHelpers`). `ExampleTest` files are Laravel's leftovers.
- **Environment** (`phpunit.xml`): SQLite **in memory**, sync queue, array session/cache, throwaway `ADMIN_*` values. Tests use `RefreshDatabase` (fresh migrated database per test) and `$seed = true` (real seed data). Uploads use `Storage::fake`, Node tools `Process::fake` – **the real database and files are never touched**.
- **Important classes**: `AdminAccessTest` (every admin route needs auth+admin), `AdminAuthenticationTest` (login, rate limit, session, no admin registration), `RegistrationTest`, `AccountMenuTest`, `VehicleCrudTest`, `VehicleManagementTest`, `VehicleImageManagementTest`, `CategoryManagementTest`, `ManufacturerManagementTest`, `MilestoneManagementTest`, `ModelManagementTest` (3D workflow), `ModelPipelineTest` (real Node tools), `AdminDashboardTest`, and public pages (`HomePageTest`, `VehiclePageTest`, `JeskoPageTest`, `VehicleStudioTest`, `ManufacturerPageTest`, `VehicleDirectoryTest`, `SearchEndpointTest`…).
- **Run**: `php artisan test` (376 tests at the time of writing).

### 1.14 Generated files and dependencies

Not explained file by file: `vendor/` (PHP packages via Composer – Laravel itself), `node_modules/` (JS packages via npm: Vite, Tailwind, Three.js, glTF tools), `public/build/` (Vite output), `storage/` (logs, compiled views, sessions), `bootstrap/cache/`.

---

## 2. How everything communicates

### Flow 1 – A visitor opens a vehicle page (`/vehicles/aston-martin-db12`)

1. `public/index.php` boots Laravel; the `web` middleware group starts the session.
2. `routes/web.php` matches `GET /vehicles/{vehicle}` → `VehicleController@show`.
3. **Route model binding** finds `Vehicle` with slug `aston-martin-db12` (`getRouteKeyName()`); an unknown slug triggers `missing()` → `pages/vehicle-not-found` (404).
4. `VehicleController::show()`:
   - `has_3d_experience` false → normal page.
   - `$vehicle->load([...])` eager-loads manufacturer, category, exterior and interior images.
   - splits photographs into hero / design / galleries.
   - `VehicleService::relatedTo($vehicle, 3)` → related vehicles.
   - `Vehicle3DService::studioFor($vehicle)` → framing (`vehicle_3d_settings` + `config/vehicle_3d.php` preset), published model URL (if its file exists), reflection brightness, 8 captions.
5. `view('pages.vehicle', [...])` renders `pages/vehicle.blade.php` inside `components/layouts/app`; `SiteNavigationComposer` adds the menu categories and footer count. `vehicle/studio.blade.php` writes the studio data as JSON in `<script data-studio-config>`.
6. Browser loads `app.css` and `app.js`. `vehicle-studio.js` follows the scroll; when the studio section approaches, it `import()`s `three/vehicle-studio-scene.js` → `createVehicleStudioScene()` builds the room, loads the GLB with `model-loader.js`, applies reflections and the camera path.

### Flow 2 – An administrator creates a vehicle

1. `GET /admin/vehicles/create` → `auth` (signed in?) → `admin` (`EnsureUserIsAdmin`: `is_admin`?) → `Admin\VehicleController@create` → `admin/vehicles/create` (with `form.blade.php`, manufacturers & categories for the dropdowns).
2. `POST /admin/vehicles` (with CSRF token) → same middleware → **`VehicleRequest`** validates (`prepareForValidation` builds the slug from manufacturer + model; rules; power must match horsepower). On failure: back to the form with errors and old input.
3. `VehicleController@store` → `fillFromRequest()` (`fill()` + `manufacturer()->associate()` / `category()->associate()`) → `has_3d_experience = false` → `save()`.
4. `ActivityLog::record('created', 'vehicle', …)` → `admin_activities`.
5. Redirect to `admin.vehicles.show` with a flash `status` message shown by `components/admin/flash`.

### Flow 3 – An administrator edits a vehicle

1. `GET /admin/vehicles/{vehicle}/edit` → middleware → `VehicleController@edit` → `admin/vehicles/edit` (form filled with current values; slug shown but locked).
2. `PUT /admin/vehicles/{vehicle}` (form uses `@method('PUT')`) → `VehicleRequest` (slug not part of the rules when editing) → `VehicleController@update` → `fillFromRequest()` → `save()` → `ActivityLog` → redirect with "Changes saved.". The public page shows the change immediately (same `vehicles` row).

### Flow 4 – An administrator uploads a photograph

1. On `admin/vehicles/show`, "Add exterior photograph" → `GET /admin/vehicles/{vehicle}/images/create?type=exterior` → `VehicleImageController@create` → `admin/vehicle-images/create`; `image-preview.js` previews the chosen file.
2. `POST /admin/vehicles/{vehicle}/images` (multipart) → **`VehicleImageRequest`** checks content type, size, width and credits.
3. `VehicleImageController@store` → `VehicleImageStorage::store()` saves the file to `public/uploads/vehicles/{slug}/{random}.jpg` (disk `uploads`) → creates the `VehicleImage` row at the end of its type (`sort_order`). If the row cannot be saved, the file is deleted (no orphan).
4. `ActivityLog` → redirect to the vehicle page `#photographs`. The public vehicle page now uses the photo (order decides hero/design/gallery).

### Flow 5 – An administrator registers a 3D model

1. `GET /admin/models/{vehicle}` → `VehicleModelController@show` (+ `ModelOverview::describe`) shows the status banner and "Add a model", listing files from `ModelFiles::registrableFiles()` (`public/models/**/*.glb`).
2. `POST /admin/models/{vehicle}/register` → `VehicleModelController@register` → **`ModelLibrary::register()`**:
   - path must be in the list (blocks `../` tricks) and not registered yet;
   - `createOriginal()` stores size and SHA-256 in `vehicle_models`;
   - `validate()` → `ModelInspector::inspect()` → `NodeScript::run('inspect.mjs')` (Khronos validator) → status *awaiting approval* or *invalid*;
   - **size rule**: larger than 60 MB (and not a dedicated experience) → `queueOptimization()` → `OptimizeVehicleModel` job in the `jobs` table.
3. The queue worker runs the job → `ModelLibrary::runOptimization()` → `optimize.mjs` writes a **new** file → validated again → new `VehicleModel` (optimised copy). The page polls `GET …/status` and refreshes.
4. The admin previews (`model-page.js` → `model-viewer.js`), approves (`previewed=1` required), publishes → `ModelLibrary::publish()` sets `vehicle_3d_settings.published_model_id` (previous kept for rollback). The public page now gets that model through `Vehicle3DService::studioFor()`.

### Flow 6 – A user opens the Koenigsegg Jesko page

1. `GET /vehicles/koenigsegg-jesko` → `VehicleController@show` → `has_3d_experience` is **true** → `experience()`.
2. Loads relations + `experience` (`vehicle_experiences`: scenes, specifications, related…); `Vehicle3DService::experienceFor()` returns the published Jesko model **or** the fallback `models/jesko/koenigsegg-jesko-attack.glb` from `config/vehicle_3d.php`.
3. Renders `pages/jesko.blade.php` (+ `jesko/*` partials); `jesko/experience.blade.php` has `data-vehicle-studio="jesko"` and the JSON data.
4. `vehicle-studio.js` lazy-loads `three/jesko-experience.js` → `createJeskoExperienceScene()` (its own camera path, light panels, material presets, side-wall fading).

### Flow 7 – A user logs in or registers

**Register**: `GET /register` (`guest`) → `RegisterController@create` → `auth/register`.
`POST /register` (throttled) → `RegisterRequest` → `RegisterController@store` → new `User` (name, email, password **hashed** by the `hashed` cast, `is_admin = false`) → `Auth::login()` → `session()->regenerate()` → redirect home → the header's `account-menu` shows the name and "User".

**Login (everyone)**: `GET /login` → `UserLoginController@create` → `auth/login`; `POST /login` → `AdminLoginRequest` → rate-limit check → stored email looked up case-insensitively → `Auth::attempt()` → regenerate session → **administrator**: activity "signed in" → the admin page they asked for, or `/admin`; **website user**: home. A wrong password or unknown email gets the same generic message.

**Logout (everyone)**: `POST /logout` → `UserLoginController@destroy` → administrators: activity "signed out" → `Auth::logout()` → session invalidated → home. (`GET /admin/login` only redirects to `/login`.)

### Flow 8 – The employer demo account

A read-only administrator for employers and recruiters (see "Employer Demo Access" in the README).

- **Creating it**: `php artisan admin:demo-account` (`App\Console\Commands\CreateDemoAdmin`). The command generates a random 20-character password and **displays it once in the terminal**. Only its bcrypt hash is stored. Running the command again changes nothing; `--reset-password` issues a new password. The command never changes the main administrator and never promotes an existing ordinary account.
- **Its email**: `config/admin.php` → `demo_email`, configurable through `DEMO_ADMIN_EMAIL` in `.env` (default `employer-demo@yourdomain.com`). `User::isDemo()` compares an account's email with it, ignoring letter case.
- **Signing in**: the shared `/login` route, like every account. It has `is_admin = true`, so it is taken to the dashboard and can **view** every Admin Panel page.
- **Read-only**: `EnsureUserIsAdmin` refuses every `POST`, `PUT`, `PATCH` and `DELETE` from this account before the controller runs, so it cannot create, edit, delete, upload or publish anything. Pages go back with the message "This is a read-only demonstration account: changes are disabled."; background (JSON) requests get a 403. Signing out (`/logout`, outside the Admin Panel) still works.

---

## 3. Laravel concepts explained with this project

**Routes** – the list of URLs the application answers. In `routes/web.php`,
`Route::get('/vehicles/{vehicle}', [VehicleController::class, 'show'])->name('vehicles.show')`
connects a URL to a controller method and gives it a name, so views link with
`route('vehicles.show', $vehicle)` instead of typing URLs.

**Controllers** – classes that receive a request and return a response. `HomeController`
returns a view; `Admin\VehicleController@store` saves data and redirects. They stay
short because the heavy logic is in services and form requests.

**Models** – PHP classes for database tables. `Vehicle` represents a row in `vehicles`;
`$vehicle->manufacturer->name` reads a related row without writing SQL.

**Views** – Blade templates that produce HTML. `pages/vehicle.blade.php` receives
`$vehicle`, `$heroImage`, `$studio`… from the controller and includes partials such as
`@include('pages.vehicle.hero')`. Components (`<x-vehicle-card :vehicle="$vehicle" />`)
are reusable pieces.

**MVC** – Model (`Vehicle`), View (`pages/vehicle.blade.php`), Controller
(`VehicleController`). The controller asks the model for data and hands it to the view;
the view never queries the database (even the menu data comes from
`SiteNavigationComposer`).

**Eloquent ORM** – Laravel's way to use the database through objects:
`Category::withCount('vehicles')->orderBy('sort_order')->get()` (admin category list),
`$vehicle->load(['manufacturer', 'category', 'exteriorImages'])` (eager loading to avoid
many small queries), `$category->vehicles()->count()` (relationship query).

**Migrations** – PHP files that create and change tables, so the database structure is
in Git and can be rebuilt. Example: `2026_11_10_000004_create_vehicles_table` with
`foreignId('category_id')->constrained()->restrictOnDelete()`;
`2026_11_26_000001_add_reflection_brightness…` adds one column later without touching data.

**Middleware** – checks that run before the controller. `['auth', 'admin']` on the Admin
Panel: `auth` sends guests to `/login`, `EnsureUserIsAdmin` returns 403 for
non-administrators.

**Authentication** – *who are you?* `Auth::attempt()` compares the password with the
bcrypt hash; the session remembers the user; `Auth::logout()` + `session()->invalidate()`
sign out. `session()->regenerate()` after login prevents session fixation;
`RateLimiter` limits guessing.

**Authorization** – *what may you do?* Here it is role-based: the `is_admin` column.
It is checked in `EnsureUserIsAdmin` (whole Admin Panel) and in `UserLoginController`
(which sends administrators to the Admin Panel and everyone else home), and it is
protected from forms because `is_admin` is not in `User::$fillable`.

**Validation** – Form Requests such as `VehicleRequest` and `RegisterRequest` define
rules (`required`, `email:rfc`, `confirmed`, custom closures such as the case-insensitive "email already taken" check).
Laravel redirects back with `$errors` and `old()` input automatically; the views show
messages with `@error('field')`.

**Services** – classes for reusable logic: `VehicleService` (the same filtering for the
public site and the admin list), `VehicleImageStorage` (files), `ModelLibrary` (3D rules).
Controllers get them by **dependency injection**: `public function show(Vehicle $vehicle, VehicleService $vehicleService)`.

**CRUD** – Create, Read, Update, Delete. `Route::resource('categories', …)` creates the
seven conventional routes (`index`, `create`, `store`, `show`, `edit`, `update`,
`destroy`) handled by `Admin\CategoryController`. The same exists for manufacturers,
vehicles, milestones and photographs.

**File uploads** – the form uses `enctype="multipart/form-data"`; `VehicleImageRequest`
validates the file; `VehicleImageStorage::store()` calls
`Storage::disk('uploads')->putFileAs()` with a random name in
`public/uploads/vehicles/{slug}`; the path is saved in `vehicle_images.path`; deleting
removes only uploaded files. 3D models follow the same idea with `ModelFiles`.

**Database relationships** – `Vehicle::manufacturer()` (*belongsTo*: vehicles has
`manufacturer_id`), `Manufacturer::vehicles()` (*hasMany*), `Manufacturer::page()`
(*hasOne*), `Vehicle3DSetting::publishedModel()` (*belongsTo* another model). Database
rules (*cascade*, *restrict*, *nullOnDelete*) decide what happens on delete.

---

## 4. Presentation preparation

### A. Architecture overview

- **Server-rendered MVC website** in Laravel 12. Each URL → route → middleware →
  controller → (form request, services, Eloquent models, SQLite) → Blade view → HTML.
- **Two audiences, two areas**: the public exhibition (`layouts/app`, `app.css/js`) and
  the Admin Panel (`layouts/admin`, `admin.css/js`, `/admin`, protected by `auth` + `admin`).
- **Business logic in services**, validation in form requests, controllers stay thin.
- **Content in the database**, seeded from `database/seeders/data`; administrators manage
  it through CRUD screens; every change is recorded by `ActivityLog`.
- **3D**: plain Three.js modules loaded only when needed; models managed in the Admin
  Panel (validate → optimise in a queued job → preview → approve → publish), read by the
  public pages only through `Vehicle3DService`.
- **Accounts**: administrators (seeded from `.env`) and website users (self-registration,
  always normal users).
- **Quality**: 376 automated PHPUnit tests with an in-memory database.

### B. File table

| File path | Responsibility | Communicates with |
|---|---|---|
| `routes/web.php` | all URLs, middleware groups | every controller |
| `bootstrap/app.php` | middleware alias `admin`, auth/guest redirects | `EnsureUserIsAdmin`, routes |
| `app/Http/Middleware/EnsureUserIsAdmin.php` | 403 for non-administrators | `User::is_admin`, admin routes |
| `app/Http/Controllers/HomeController.php` | homepage | `Category`, `Manufacturer`, `pages/home` |
| `app/Http/Controllers/VehicleController.php` | directory, vehicle page, Jesko page | `VehicleService`, `Vehicle3DService`, `Vehicle`, `pages/vehicle`, `pages/jesko` |
| `app/Http/Controllers/CategoryController.php` | category pages | `VehicleService`, `VehicleFilterRequest` |
| `app/Http/Controllers/ManufacturerController.php` | manufacturer pages | `Manufacturer`, `VehicleService` |
| `app/Http/Controllers/SearchController.php` | search JSON | `VehicleService`, `site/search.js` |
| `app/Http/Controllers/Auth/RegisterController.php` | sign-up | `RegisterRequest`, `User`, `Auth` |
| `app/Http/Controllers/Auth/UserLoginController.php` | sign-in/out for everyone | `Auth`, `RateLimiter`, `ActivityLog` |
| `app/Http/Controllers/Admin/DashboardController.php` | dashboard figures | models, `Vehicle3DService`, `ModelLibrary`, `ActivityLog` |
| `app/Http/Controllers/Admin/VehicleController.php` | vehicles CRUD | `VehicleRequest`, `VehicleService`, `VehicleImageStorage`, `ModelFiles` |
| `app/Http/Controllers/Admin/VehicleImageController.php` | photographs CRUD + order | `VehicleImageRequest`, `VehicleImageStorage` |
| `app/Http/Controllers/Admin/CategoryController.php` | categories CRUD | `CategoryRequest`, `Category` |
| `app/Http/Controllers/Admin/ManufacturerController.php` | manufacturers CRUD | `ManufacturerRequest`, `Manufacturer` |
| `app/Http/Controllers/Admin/ManufacturerMilestoneController.php` | milestones CRUD | `ManufacturerMilestoneRequest` |
| `app/Http/Controllers/Admin/VehicleModelController.php` | 3D model management | `ModelLibrary`, `ModelOverview`, `ModelFiles` |
| `app/Services/VehicleService.php` | vehicle queries (filter, search, related) | `Vehicle`, `VehicleFilters` |
| `app/Services/Vehicle3DService.php` | 3D data for public pages | `Vehicle3DSetting`, `VehicleModel`, `config/vehicle_3d.php` |
| `app/Services/VehicleImageStorage.php` | photo files | `uploads` disk |
| `app/Services/ActivityLog.php` | activity records | `AdminActivity` |
| `app/Services/Models/ModelLibrary.php` | 3D workflow rules | `ModelFiles`, `ModelInspector`, `NodeScript`, job |
| `app/Jobs/OptimizeVehicleModel.php` | background optimisation | `ModelLibrary` |
| `app/Models/Vehicle.php` | central model | all vehicle relations |
| `app/Models/User.php` | accounts | auth, `is_admin` |
| `app/View/Composers/SiteNavigationComposer.php` | menu/footer data | `layouts/app` |
| `resources/views/components/layouts/app.blade.php` | public shell | header/footer components, Vite |
| `resources/views/pages/vehicle.blade.php` | vehicle page | `pages/vehicle/*`, `vehicle-studio.js` |
| `resources/js/site/vehicle-studio.js` | 3D section driver | `three/vehicle-studio-scene.js`, `three/jesko-experience.js` |
| `resources/js/three/vehicle-studio-scene.js` | shared 3D studio | `studio-room`, `model-loader`, `studio-environment` |
| `config/vehicle_3d.php` | 3D presets, threshold, profiles | `Vehicle3DService`, `ModelLibrary` |
| `database/seeders/DatabaseSeeder.php` | seeding order | all seeders, `seeders/data/*` |

### C. How a request travels

```
Browser
  │  GET /vehicles/aston-martin-db12
  ▼
public/index.php ──► Laravel kernel (bootstrap/app.php)
  │
  ▼
routes/web.php ── match route ──► middleware (web: session, CSRF;
  │                                [admin routes: auth ► admin])
  ▼
Route model binding ── Vehicle (slug) from SQLite
  │
  ▼
Controller (VehicleController@show)
  │   ├─ Form Request (validation, if any)
  │   ├─ Services (VehicleService, Vehicle3DService)
  │   └─ Eloquent models ◄──► database/database.sqlite
  ▼
Blade view (pages/vehicle + partials, layouts/app, components)
  │   └─ View composer adds menu data
  ▼
HTML response ──► Browser loads app.css / app.js (Vite build)
                     └─ vehicle-studio.js ► import() Three.js ► GET model .glb
```

For a form (POST) the end is different: controller saves through the model →
`ActivityLog` → **redirect** with a flash message (Post/Redirect/Get).

### D. The 20 most important files

1. `routes/web.php`
2. `bootstrap/app.php`
3. `app/Http/Middleware/EnsureUserIsAdmin.php`
4. `app/Models/Vehicle.php`
5. `app/Models/User.php`
6. `app/Http/Controllers/VehicleController.php`
7. `app/Http/Controllers/Admin/VehicleController.php`
8. `app/Http/Requests/Admin/VehicleRequest.php`
9. `app/Http/Controllers/Admin/VehicleImageController.php`
10. `app/Services/VehicleImageStorage.php`
11. `app/Services/VehicleService.php`
12. `app/Services/Vehicle3DService.php`
13. `app/Services/Models/ModelLibrary.php`
14. `app/Http/Controllers/Admin/VehicleModelController.php`
15. `app/Http/Controllers/Auth/UserLoginController.php`
16. `app/Http/Controllers/Auth/RegisterController.php` (+ `Requests/Auth/RegisterRequest.php`)
17. `database/migrations/2026_11_10_000004_create_vehicles_table.php`
18. `database/seeders/DatabaseSeeder.php`
19. `resources/views/pages/vehicle.blade.php` (+ `components/layouts/app.blade.php`)
20. `resources/js/site/vehicle-studio.js` (+ `three/vehicle-studio-scene.js`)

### E. Questions a teacher might ask

**Why did you use services instead of putting everything in controllers?**
The same logic is needed in several places. `VehicleService::filteredQuery()` is used by
the public directory, the category pages and the admin vehicle list, so the filtering
rules are written once. `ModelLibrary` holds all 3D rules so `VehicleModelController`
only handles HTTP. Services are also easy to test.

**How do you stop normal users from entering the Admin Panel?**
Every `/admin` route (except sign-in) has `['auth', 'admin']`. `auth` requires a session;
`EnsureUserIsAdmin` returns 403 unless `is_admin` is true. The admin login also adds
`'is_admin' => true` to `Auth::attempt()`. `AdminAccessTest` checks every admin route
automatically.

**Can someone make themselves an administrator by registering?**
No. The sign-up form has no role field, `RegisterRequest` has no rule for one,
`RegisterController` copies only name/email/password and sets `is_admin = false`, and
`is_admin` is not fillable on `User`. Only `AdminUserSeeder` creates the administrator.
`RegistrationTest` sends `is_admin=1` and proves it is ignored.

**How are passwords stored?**
Hashed with bcrypt by the `'password' => 'hashed'` cast on `User`. Login compares with
`Auth::attempt()`; the plain password is never stored or sent back to forms.

**What happens if two vehicles get the same slug?**
`VehicleRequest` creates the slug from manufacturer + model and validates it with
`Rule::unique('vehicles', 'slug')`; the column is also unique in the database.

**Why can't a category be deleted?**
`vehicles.category_id` uses `restrictOnDelete()`. `Admin\CategoryController@destroy`
checks first and explains "Move them to another category first" instead of failing.

**How do file uploads work and where are files stored?**
`VehicleImageRequest` validates the real content (not the name), size and width;
`VehicleImageStorage::store()` saves to `public/uploads/vehicles/{slug}` with a random
name; only the path is stored in the database. Committed project photos in
`public/images` are never deleted.

**What is route model binding?**
`{vehicle}` in the URL is turned into a `Vehicle` object automatically, looked up by
slug (`getRouteKeyName()`). Nested admin routes use `scoped()`, so a photograph can only
be reached through its own vehicle.

**How is the 3D model loaded without slowing every page?**
`vehicle-studio.js` uses an `IntersectionObserver` and `import()`; Vite puts Three.js in
separate files that are only downloaded when the 3D section approaches. Large models are
optimised (Meshopt/Draco) and decoded by `model-loader.js`.

**Why a queue for 3D optimisation?**
Optimising a 100+ MB model takes time. `ModelLibrary::queueOptimization()` stores a
`ModelOptimization` row and dispatches `OptimizeVehicleModel`; the queue worker does the
work while the admin page polls `status` and shows Queued/Running/Completed, with Cancel.

**How do you know your application works?**
376 PHPUnit tests (in-memory SQLite, faked storage and processes) cover every CRUD
operation, validation, authorization, the 3D workflow and the public pages, plus manual
Firefox checks of the Admin Panel during development.

**What is the difference between `has_3d_experience` and a published model?**
`has_3d_experience` (only the Jesko) chooses the dedicated page template
(`VehicleController::experience()`); a published model (`vehicle_3d_settings.published_model_id`)
is the GLB shown in any studio. The Jesko falls back to its config file until a model is published.

**Known limitations you could mention honestly**
Manufacturer page texts and the Jesko experience content are seeded but not editable in
the Admin Panel; "Homepage content" is marked *Soon*; there is no email verification or
password reset; 3D optimisation needs a running queue worker.
