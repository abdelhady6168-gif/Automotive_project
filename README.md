# AUTOMOTIVE — A Cinematic Car Exhibition

A digital automotive exhibition built with **Laravel 12** and **Three.js**. Visitors browse 33 vehicles from 11 manufacturers through editorial pages, live-filtered collections and real-time 3D studio scenes. An administrator manages the whole collection (vehicles, photographs, categories, manufacturers and 3D models) through a dedicated Admin Panel.

The interface was first designed as a React (Figma Make) concept and then rebuilt from scratch with Laravel Blade components, Tailwind CSS and plain JavaScript. The React Three Fiber scenes were ported to plain Three.js.

---

## Employer Demo Access

Employers and recruiters can explore the Admin Panel with a dedicated demonstration account, to see and evaluate the project's administration features.

| | |
|---|---|
| **Login URL** | `https://your-deployed-domain.com/login` *(placeholder: the live address will be added once the site is deployed)* |
| **Demo email** | `employer-demo@yourdomain.com` *(placeholder domain)* |
| **Password** | Provided privately on request. It is never published in this repository. |
| **Access** | Administrator demonstration account, **read-only**: every Admin Panel page can be opened, but changes (creating, editing, deleting, uploading, publishing) are disabled. |
| **Purpose** | Lets employers and recruiters explore the admin dashboard and evaluate the project's administration features. |

After signing in at `/login`, you are taken straight to the admin dashboard.

> **For the project owner:** run `php artisan admin:demo-account` on the server to create this account. The command generates a random password, shows it **once** in the terminal and stores only its hash. Running the command again changes nothing; `php artisan admin:demo-account --reset-password` issues a new password. The email can be changed with `DEMO_ADMIN_EMAIL` in `.env`.

---

## Contents

- [Employer Demo Access](#employer-demo-access)
- [Features](#features)
- [Screenshots](#screenshots)
- [Technology stack](#technology-stack)
- [Architecture](#architecture)
- [Requirements](#requirements)
- [Installation](#installation)
- [Administrator account](#administrator-account)
- [Running the development servers](#running-the-development-servers)
- [Running the tests](#running-the-tests)
- [Attribution](#attribution)
- [Known limitations](#known-limitations)

---

## Features

### Public website

- **Homepage**: a cinematic hero, featured collections and an introduction to the exhibition.
- **Collections**: Luxury Cars, Sports Cars and Pickup Trucks, each with live filtering that needs no page reload.
- **Vehicle directory** (`/vehicles`): search, filter and sort all 33 vehicles.
- **Vehicle pages**: specifications, editorial text, a photo gallery and an **eight-scene 3D studio** in which the camera moves around the car as the page scrolls.
- **Koenigsegg Jesko experience**: a dedicated full-page 3D presentation.
- **Manufacturer pages** with history milestones.
- **Search and compare** overlays, plus a responsive mobile navigation sheet.
- **Website accounts**: visitors can sign up, sign in and sign out (`/register`, `/login`, `/logout`). A helmet icon in the header shows the account menu.

### Admin Panel (`/admin`)

- **One sign-in for everyone** at `/login`: administrators are taken to the Admin Panel, other users to the website. Failed attempts are rate-limited, and the session ID is regenerated on every sign-in.
- **Dashboard** showing collection statistics and recent administrator activity.
- **Full CRUD** for vehicles, vehicle photographs (upload, reorder, edit, delete), categories, manufacturers and manufacturer milestones.
- **3D model management** for each vehicle:
  - upload a `.glb` file, or register one already on the server;
  - automatic validation with the official Khronos glTF validator;
  - inspection: triangle, texture and material counts;
  - optional queued optimisation (Draco/Meshopt compression, texture resizing), which can be cancelled;
  - approve or reject;
  - publish, unpublish and roll back;
  - per-vehicle camera framing (scale, position, rotation, camera) and reflection brightness;
  - a live 3D preview.
- **Activity log** recording every administrator action.

### Security

- Administrator rights can never be obtained through registration: `is_admin` is not mass-assignable, and every new account is created as a normal user.
- Every Admin Panel route is protected by the `auth` middleware and a custom `admin` middleware, which returns 403 to signed-in non-administrators.
- Every form is CSRF-protected and validated by a Form Request class.
- Passwords are hashed with bcrypt, and sign-in forms never reveal whether an email address exists.

---

## Screenshots

> **Screenshots pending.** Images will be added to `docs/screenshots/` before release. Until then, the table below lists the planned screenshots; none of these files exist yet.

| # | Screen | Planned file |
|---|--------|--------------|
| 1 | Homepage hero | *placeholder* `docs/screenshots/01-home.png` |
| 2 | Vehicle page — 3D studio | *placeholder* `docs/screenshots/02-vehicle-studio.png` |
| 3 | Koenigsegg Jesko 3D experience | *placeholder* `docs/screenshots/03-jesko-experience.png` |
| 4 | Vehicle directory with filters | *placeholder* `docs/screenshots/04-directory.png` |
| 5 | Admin dashboard | *placeholder* `docs/screenshots/05-admin-dashboard.png` |
| 6 | Admin 3D model page (validation and lighting) | *placeholder* `docs/screenshots/06-admin-3d-models.png` |
| 7 | Sign-up page | *placeholder* `docs/screenshots/07-sign-up.png` |

---

## Technology stack

| Layer | Technology |
|-------|------------|
| Back end | PHP 8.2+, Laravel 12 |
| Database | SQLite |
| Templates | Blade components |
| Styling | Tailwind CSS 4 |
| Front end | Plain JavaScript (ES modules), bundled with Vite 7 |
| 3D | Three.js 0.187 (GLTFLoader, DRACOLoader, Meshopt) |
| 3D tooling (server side) | Node.js with glTF Transform 4.5, the Khronos glTF validator, meshoptimizer, Draco and sharp |
| Queue | Laravel queues (database driver) for model optimisation |
| Testing | PHPUnit 11 through `php artisan test` |

---

## Architecture

The project follows Laravel's conventions, with thin controllers and business logic in dedicated classes.

```
app/
├── Http/
│   ├── Controllers/          Public pages (Home, Category, Manufacturer, Vehicle, Search)
│   │   ├── Admin/            Admin Panel CRUD + 3D model management
│   │   └── Auth/             Administrator sign-in, public sign-in and registration
│   ├── Requests/             Form Request validation (one class per form)
│   └── Middleware/           EnsureUserIsAdmin (the "admin" middleware)
├── Models/                   Eloquent models and relationships
├── Services/                 Business logic used by the controllers
│   ├── VehicleService.php        filtering, sorting, searching
│   ├── Vehicle3DService.php      everything the public 3D scenes need
│   ├── VehicleImageStorage.php   photo uploads
│   ├── ActivityLog.php           administrator activity log
│   └── Models/                   3D pipeline: ModelLibrary, ModelInspector, ModelFiles, ModelOverview, NodeScript
├── Jobs/OptimizeVehicleModel.php queued 3D model optimisation
└── View/                     View composers (shared navigation data)

config/vehicle_3d.php         3D framing presets and model pipeline settings
config/admin.php              administrator account, read from .env (ADMIN_*)
database/migrations/          schema
database/seeders/             exhibition content (data/*.php) and the administrator
resources/views/              Blade pages and components (site/, admin/, auth/)
resources/js/site/            filters, search, dialogs, account menu, 3D studio loader
resources/js/three/           Three.js scenes (vehicle studio, Jesko experience)
resources/js/admin/           Admin Panel scripts, including the 3D model preview
scripts/gltf/                 Node.js scripts run by Laravel to inspect and optimise models
tests/Feature/                feature tests
```

**Key design decisions**

- **Validation lives in Form Requests**, so controllers receive data that has already been validated.
- **Route model binding by slug** gives readable URLs such as `/vehicles/aston-martin-db12`. Nested admin routes use scoped bindings, so a photo can only be edited through its own vehicle.
- **Services** keep controllers short and make the logic testable.
- **The 3D pipeline runs on the server.** Laravel's `Process` facade calls the Node.js scripts in `scripts/gltf/` to validate and optimise models. Long optimisations run on the queue and can be cancelled from the Admin Panel.
- **Three.js loads only when needed.** The 3D code is dynamically imported only on pages that have a 3D scene.
- **Content lives in the database**, seeded from plain PHP data files in `database/seeders/data/`, so it is editable through the Admin Panel.

A detailed walkthrough of every layer is in [`docs/project-guide.md`](docs/project-guide.md). The Jesko model's optimisation is documented in [`docs/jesko-model-optimisation.md`](docs/jesko-model-optimisation.md).

---

## Requirements

- **PHP 8.2 or newer** with the `pdo_sqlite`, `mbstring`, `openssl` and `fileinfo` extensions
- **Composer 2**
- **Node.js 20.19+ or 22.12+** with npm. This is required by Vite 7, and also by the server-side 3D model scripts.

No separate database server is needed: the project uses SQLite.

---

## Installation

```bash
# 1. Clone the repository and enter it
git clone <repository-url> automotive
cd automotive

# 2. Install the PHP and JavaScript dependencies
composer install
npm install

# 3. Create the environment file and the application key
cp .env.example .env          # Windows (cmd): copy .env.example .env
php artisan key:generate

# 4. Set ADMIN_NAME, ADMIN_EMAIL and ADMIN_PASSWORD in .env
#    (see "Administrator account" below)

# 5. Create the SQLite database and its tables
#    (confirm when asked to create database/database.sqlite)
php artisan migrate

# 6. Seed the exhibition content and the administrator account
php artisan db:seed

# 7. Build the front-end assets
npm run build
```

> `composer setup` runs steps 2, 3, 5 and 7 in one command, but it does **not** seed the database. Run `php artisan db:seed` afterwards.

---

## Administrator account

The administrator account is **never** created through the website. It comes from three variables in your own `.env` file:

```dotenv
ADMIN_NAME="Your Name"
ADMIN_EMAIL=admin@example.com
ADMIN_PASSWORD=choose-a-long-password   # at least 12 characters
```

`php artisan db:seed` creates the account. To create the administrator or update its password later without touching any other data, run:

```bash
php artisan db:seed --class=AdminUserSeeder
```

Then sign in at **`/login`**, the same page every user signs in through. Administrators are taken straight to the Admin Panel (`/admin`).

- Accounts created through the public sign-up page (`/register`) are always normal users and cannot open the Admin Panel.
- Never commit your `.env` file. It is excluded by `.gitignore`.

---

## Running the development servers

```bash
composer run dev
```

This starts three processes together:

| Process | Purpose |
|---------|---------|
| `php artisan serve` | the Laravel application at <http://127.0.0.1:8000> |
| `php artisan queue:listen` | the queue worker that runs 3D model optimisations |
| `npm run dev` | the Vite dev server with hot reloading |

Stop all three with `Ctrl+C`. Without the queue worker, the site works normally, but model optimisations stay queued.

---

## Running the tests

```bash
php artisan test
```

- The tests use an **in-memory SQLite database** with throwaway administrator credentials (see `phpunit.xml`), so they never touch your real database or `.env` values.
- File uploads use Laravel's fake storage disk, and calls to the Node.js scripts are faked.
- The suite has **397 tests**, covering:
  - every public page;
  - sign-in, registration and authorisation;
  - every Admin Panel CRUD action, including validation and edge cases;
  - the 3D model pipeline;
  - the configuration that the 3D scenes receive.

---

## Attribution

### Photography

- **Vehicle photographs** come mainly from **Wikimedia Commons** (CC BY-SA 4.0, CC BY-SA 3.0, CC BY 4.0, CC BY 2.0, CC0 and public domain), with a few from **Unsplash** (Unsplash License).
- **Background photographs** are from **Unsplash** (Unsplash License).

For every image, the creator, source page and licence are stored with it: in `database/seeders/data/vehicles.php` for vehicle photos, and `config/site_media.php` for backgrounds. The website shows them in the footer's **Image credits** panel. Images under CC BY-SA keep their original licence and are not covered by any licence that applies to this project's code.

### Fonts

Inter, Barlow Condensed and Cormorant Garamond are self-hosted under the SIL Open Font License. Each licence is included next to its font files in `public/fonts/`.

### Koenigsegg Jesko 3D model

The Koenigsegg Jesko experience uses a **modified version** of this model:

| | |
|---|---|
| **Title** | [2024 Koenigsegg Jesko Attack #7378](https://sketchfab.com/3d-models/2024-koenigsegg-jesko-attack-7378-e4e966bcfdf14a8dbc6c837764cb026b) |
| **Creator** | [HYPR:IMPS 3D](https://sketchfab.com/HYPRIMPS3D) |
| **Source** | Sketchfab: <https://sketchfab.com/3d-models/2024-koenigsegg-jesko-attack-7378-e4e966bcfdf14a8dbc6c837764cb026b> |
| **Licence** | [Creative Commons Attribution 4.0 International (CC BY 4.0)](https://creativecommons.org/licenses/by/4.0/) |
| **File in this project** | `public/models/jesko/koenigsegg-jesko-attack.glb` |

**Changes made:** the file was optimised to reduce its download size (84.41 MB → 63.26 MB). Its textures were re-encoded to WebP (lossless, or high-quality lossy where the difference is not visible), and six duplicate textures were merged. The geometry and texture dimensions were not changed. All changes are documented in [`docs/jesko-model-optimisation.md`](docs/jesko-model-optimisation.md).

The model is credited here as the licence requires. Its use does not imply that the creator endorses this project.

### Libraries

- **Draco decoder:** `public/vendor/draco/` contains the Draco decoder files copied unchanged from the `three` npm package (see the README in that folder).

### Trademarks

Vehicle and manufacturer names are trademarks of their respective owners. This is a non-commercial portfolio project and is not affiliated with or endorsed by any manufacturer.

---

## Known limitations

- **3D models uploaded through the Admin Panel are not part of the repository.** Uploaded and optimised models are stored in `public/uploads/`, which is excluded from Git, and their records exist only in the local database. After a fresh clone, only the Koenigsegg Jesko shows a 3D model; every other vehicle's studio shows "3D model reserved" until a model is uploaded and published in the Admin Panel.
- **Optimising models needs the queue worker** (`composer run dev` starts it) and Node.js on the server.
- **Some content can only be changed in the seed data, not in the Admin Panel:** the homepage, the manufacturer page content and the Jesko experience text.
- **No email features yet:** there is no email verification or password reset for website accounts.
- **The project has been developed and tested mainly with SQLite and desktop Firefox (1440×900).**
