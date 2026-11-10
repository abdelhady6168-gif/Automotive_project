<?php

namespace App\DTOs;

use App\Enums\VehicleSort;

/**
 * Carries the user's search/filter/sort choices from the controller to
 * VehicleService. The values are expected to be validated already (by a
 * FormRequest); this object only gives them a clear, typed shape.
 */
class VehicleFilters
{
    private ?string $searchTerm;

    private ?string $manufacturerSlug;

    private ?string $categorySlug;

    private VehicleSort $sort;

    public function __construct(
        ?string $searchTerm = null,
        ?string $manufacturerSlug = null,
        ?string $categorySlug = null,
        VehicleSort $sort = VehicleSort::Curated,
    ) {
        // Treat "" and "   " the same as "no search", so empty inputs never filter.
        $searchTerm = $searchTerm !== null ? trim($searchTerm) : null;

        $this->searchTerm = $searchTerm === '' ? null : $searchTerm;
        $this->manufacturerSlug = $manufacturerSlug ?: null;
        $this->categorySlug = $categorySlug ?: null;
        $this->sort = $sort;
    }

    /**
     * Build from validated query-string input using the concept's
     * parameter names: ?q=&maker=&category=&sort=
     */
    public static function fromArray(array $input): self
    {
        return new self(
            searchTerm: $input['q'] ?? null,
            manufacturerSlug: $input['maker'] ?? null,
            categorySlug: $input['category'] ?? null,
            sort: VehicleSort::tryFrom($input['sort'] ?? '') ?? VehicleSort::Curated,
        );
    }

    /** Copy of these filters locked to one category (used by category pages). */
    public function forCategory(string $categorySlug): self
    {
        return new self($this->searchTerm, $this->manufacturerSlug, $categorySlug, $this->sort);
    }

    public function getSearchTerm(): ?string
    {
        return $this->searchTerm;
    }

    public function getManufacturerSlug(): ?string
    {
        return $this->manufacturerSlug;
    }

    public function getCategorySlug(): ?string
    {
        return $this->categorySlug;
    }

    public function getSort(): VehicleSort
    {
        return $this->sort;
    }

    /**
     * True when the user has narrowed or re-ordered the list — the view shows
     * "Reset filters" in that case. The category is not counted because on a
     * category page it is fixed by the URL rather than chosen by the user.
     */
    public function isCustomised(): bool
    {
        return $this->searchTerm !== null
            || $this->manufacturerSlug !== null
            || $this->sort !== VehicleSort::Curated;
    }
}
