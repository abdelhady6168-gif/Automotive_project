<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CategoryRequest;
use App\Models\Category;
use App\Services\ActivityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Category management: /admin/categories (resource controller).
 *
 * Route::resource('categories', …) in routes/web.php connects the seven
 * conventional routes to the seven methods below. {category} in the URL is
 * a slug; route model binding turns it into a Category before we start.
 * Validation happens in CategoryRequest, before store()/update() run.
 */
class CategoryController extends Controller
{
    /** GET /admin/categories — every category with its number of vehicles. */
    public function index(): View
    {
        return view('admin.categories.index', [
            // withCount('vehicles') adds a vehicles_count column in the same query.
            'categories' => Category::withCount('vehicles')->orderBy('sort_order')->get(),
        ]);
    }

    /** GET /admin/categories/create — the empty form. */
    public function create(): View
    {
        return view('admin.categories.create', [
            'category' => new Category(['sort_order' => CategoryRequest::nextSortOrder(), 'title_style' => 'condensed']),
            'heroImages' => CategoryRequest::heroImages(),
        ]);
    }

    /** POST /admin/categories — save a new category. */
    public function store(CategoryRequest $request, ActivityLog $activityLog): RedirectResponse
    {
        // validated() returns only the checked fields, never anything else that was posted.
        $category = Category::create($request->validated());

        $activityLog->record('created', 'category', $category->name, route('admin.categories.show', $category));

        return redirect()
            ->route('admin.categories.show', $category)
            ->with('status', "Category “{$category->name}” created.");
    }

    /** GET /admin/categories/{category} — details and the vehicles in it. */
    public function show(Category $category): View
    {
        $category->load(['vehicles' => fn ($query) => $query->with('manufacturer')->orderBy('sort_order')]);

        return view('admin.categories.show', ['category' => $category]);
    }

    /** GET /admin/categories/{category}/edit — the form, filled in. */
    public function edit(Category $category): View
    {
        return view('admin.categories.edit', [
            'category' => $category,
            'heroImages' => CategoryRequest::heroImages(),
        ]);
    }

    /** PUT /admin/categories/{category} — save the changes. */
    public function update(CategoryRequest $request, Category $category, ActivityLog $activityLog): RedirectResponse
    {
        $category->update($request->validated());

        $activityLog->record('updated', 'category', $category->name, route('admin.categories.show', $category));

        return redirect()
            ->route('admin.categories.show', $category) // the slug may have changed
            ->with('status', 'Changes saved.');
    }

    /** DELETE /admin/categories/{category} — only when no vehicle belongs to it. */
    public function destroy(Category $category, ActivityLog $activityLog): RedirectResponse
    {
        // The database would refuse anyway (vehicles.category_id is restrictOnDelete);
        // checking first lets us explain why instead of showing an error page.
        $vehicleCount = $category->vehicles()->count();
        if ($vehicleCount > 0) {
            return back()->with('error', "“{$category->name}” cannot be deleted: {$vehicleCount} "
                .str('vehicle')->plural($vehicleCount).' still belong to it. Move them to another category first.');
        }

        $name = $category->name;
        $category->delete();

        $activityLog->record('deleted', 'category', $name); // no link: it no longer exists

        return redirect()
            ->route('admin.categories.index')
            ->with('status', "Category “{$name}” deleted.");
    }
}
