<?php

namespace App\Services;

use App\DTOs\VehicleFilters;
use App\Enums\VehicleSort;
use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * All vehicle look-ups used by the website: filtered lists for the category
 * and archive pages, the search overlay, and related vehicles.
 *
 * Controllers call these methods instead of building queries themselves, so
 * the same rules (e.g. how searching works) apply everywhere.
 */
class VehicleService
{
    /** Search overlay: results shown before the user has typed anything. */
    private const SEARCH_DEFAULT_COUNT = 6;

    /** Search overlay: maximum results for a typed query. */
    private const SEARCH_RESULT_LIMIT = 8;

    /**
     * Vehicles matching the given filters, in the requested order.
     *
     * @return Collection<int, Vehicle>
     */
    public function filter(VehicleFilters $filters): Collection
    {
        return $this->filteredQuery($filters)->get();
    }

    /**
     * The same filtering as filter(), but as a query that has not run yet,
     * so the caller can still add to it, e.g. ->paginate(15) in the Admin
     * Panel's vehicle list. Both use exactly the same search rules.
     */
    public function filteredQuery(VehicleFilters $filters): Builder
    {
        $query = $this->baseQuery();

        if ($filters->getSearchTerm() !== null) {
            $this->whereNameContains($query, $filters->getSearchTerm());
        }

        if ($filters->getManufacturerSlug() !== null) {
            $query->where('manufacturers.slug', $filters->getManufacturerSlug());
        }

        if ($filters->getCategorySlug() !== null) {
            $query->whereRelation('category', 'slug', $filters->getCategorySlug());
        }

        $this->applySort($query, $filters->getSort());

        return $query;
    }

    /**
     * Search overlay results. With no search term it shows the first few
     * vehicles of the collection, as the concept does.
     *
     * @return Collection<int, Vehicle>
     */
    public function quickSearch(?string $term): Collection
    {
        $term = trim((string) $term);
        $query = $this->baseQuery()->orderBy('vehicles.sort_order');

        if ($term === '') {
            return $query->limit(self::SEARCH_DEFAULT_COUNT)->get();
        }

        $this->whereNameContains($query, $term);

        return $query->limit(self::SEARCH_RESULT_LIMIT)->get();
    }

    /**
     * Up to $limit vehicles from the same manufacturer or category.
     * Same-manufacturer vehicles come first, then curated order.
     *
     * @return Collection<int, Vehicle>
     */
    public function relatedTo(Vehicle $vehicle, int $limit = 3): Collection
    {
        return Vehicle::query()
            ->with('manufacturer')
            ->whereKeyNot($vehicle->id)
            ->where(function (Builder $query) use ($vehicle) {
                $query->where('manufacturer_id', $vehicle->manufacturer_id)
                    ->orWhere('category_id', $vehicle->category_id);
            })
            // CASE gives 0 to same-manufacturer rows so they sort first.
            ->orderByRaw('CASE WHEN manufacturer_id = ? THEN 0 ELSE 1 END', [$vehicle->manufacturer_id])
            ->orderBy('sort_order')
            ->limit($limit)
            ->get();
    }

    /**
     * Manufacturers for a filter dropdown: all of them, or only those that have
     * vehicles in the given category.
     *
     * @return Collection<int, Manufacturer>
     */
    public function manufacturersFor(?Category $category = null): Collection
    {
        return Manufacturer::query()
            ->when($category, fn (Builder $query) => $query->whereHas(
                'vehicles',
                fn (Builder $vehicles) => $vehicles->where('category_id', $category->id),
            ))
            ->orderBy('sort_order')
            ->get();
    }

    /**
     * Vehicles joined to their manufacturer. The join lets us search and sort
     * by manufacturer name in SQL; select('vehicles.*') keeps the result as
     * plain Vehicle models. with('manufacturer') loads each vehicle's
     * manufacturer in one extra query instead of one query per vehicle.
     */
    private function baseQuery(): Builder
    {
        return Vehicle::query()
            ->select('vehicles.*')
            ->join('manufacturers', 'manufacturers.id', '=', 'vehicles.manufacturer_id')
            ->with('manufacturer');
    }

    /**
     * Case-insensitive "contains" match on "Manufacturer Model", so a search
     * such as "porsche 911" matches across both fields, like the concept.
     *
     * The term is passed as a bound parameter (the ?), never pasted into the
     * SQL, which is what prevents SQL injection. % and _ are escaped so they
     * are treated as ordinary characters rather than LIKE wildcards.
     * ("||" is SQL-standard string concatenation, supported by SQLite.)
     */
    private function whereNameContains(Builder $query, string $term): void
    {
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);

        $query->whereRaw(
            "(manufacturers.name || ' ' || vehicles.model) LIKE ? ESCAPE '\\'",
            ['%'.$escaped.'%'],
        );
    }

    private function applySort(Builder $query, VehicleSort $sort): void
    {
        match ($sort) {
            VehicleSort::Curated => $query->orderBy('vehicles.sort_order'),
            // COLLATE NOCASE compares case-insensitively; without it SQLite
            // would put "BMW" before "Bentley" (uppercase "M" sorts before "e").
            VehicleSort::Manufacturer => $query
                ->orderByRaw('manufacturers.name COLLATE NOCASE')
                ->orderByRaw('vehicles.model COLLATE NOCASE'),
            // Equal power keeps curated order, matching the concept's stable sort.
            VehicleSort::Power => $query->orderByDesc('vehicles.power_hp')->orderBy('vehicles.sort_order'),
        };
    }
}
