{{--
    Filter bar + vehicle grid for the whole archive.

    Differences from a category page (all from the concept): four filters
    (Search, Category, Manufacturer, Sort) that sit side by side only from the
    xl breakpoint (1280px), a #111 background with a top rule, "in archive"
    in the counter and "Reset the archive" in the empty state.

    The filter bar is a normal GET form: pressing Enter (or "Apply", shown only
    when JavaScript is off) reloads /vehicles with the choices in the URL, and
    VehicleController filters on the server.

    With JavaScript, resources/js/site/collection-filters.js (the same script
    as the category pages) sends that request in the background as you type or
    choose, and swaps in only the part between @fragment and @endfragment.
--}}
<section class="border-t border-border bg-[#111] py-20 md:py-28">
    <div class="page-shell">
        <form method="get" action="{{ route('vehicles.index') }}"
              class="grid gap-5 border-y border-border py-5 xl:grid-cols-[1fr_auto_auto_auto]"
              data-collection-filters>
            <label class="flex items-center gap-3 border-b border-border pb-4 xl:border-0 xl:pb-0">
                <x-icon name="search" :size="16" class="text-red" />
                <span class="sr-only">Search all vehicles</span>
                <input name="q" value="{{ $filters->getSearchTerm() }}" maxlength="100" autocomplete="off"
                       class="w-full bg-transparent text-sm outline-none placeholder:text-muted"
                       placeholder="Search all {{ $archiveSize }} vehicles">
            </label>
            <label class="flex items-center gap-3">
                <span class="tech-label text-muted">Category</span>
                <select name="category" class="bg-transparent text-xs uppercase outline-none">
                    <option class="bg-charcoal" value="">All</option>
                    @foreach ($categories as $category)
                        <option class="bg-charcoal" value="{{ $category->slug }}"
                                @selected($filters->getCategorySlug() === $category->slug)>{{ $category->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="flex items-center gap-3">
                <span class="tech-label text-muted">Manufacturer</span>
                <select name="maker" class="bg-transparent text-xs uppercase outline-none">
                    <option class="bg-charcoal" value="">All</option>
                    @foreach ($manufacturers as $manufacturer)
                        <option class="bg-charcoal" value="{{ $manufacturer->slug }}"
                                @selected($filters->getManufacturerSlug() === $manufacturer->slug)>{{ $manufacturer->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="flex items-center gap-3">
                <span class="tech-label text-muted">Sort</span>
                <select name="sort" class="bg-transparent text-xs uppercase outline-none">
                    @foreach (App\Enums\VehicleSort::cases() as $sort)
                        <option class="bg-charcoal" value="{{ $sort->value }}" @selected($filters->getSort() === $sort)>{{ $sort->label() }}</option>
                    @endforeach
                </select>
            </label>
            {{-- Only when JavaScript is off: a way to apply the dropdowns. --}}
            <noscript>
                <button type="submit" class="tech-label text-red">Apply</button>
            </noscript>
        </form>

        <div data-collection-results>
            @fragment('vehicle-results')
                <div class="mt-10 flex items-center justify-between">
                    {{-- <!-- --> splits the text exactly as React did, so letters line up identically. --}}
                    <p class="tech-label text-muted">{{ $vehicles->count() }}<!-- --> vehicles / <!-- -->{{ $archiveSize }}<!-- --> in archive</p>
                    @if ($hasActiveFilters)
                        <a href="{{ route('vehicles.index') }}" class="tech-label text-red" data-filter-reset>Reset filters</a>
                    @endif
                </div>

                @if ($vehicles->isNotEmpty())
                    <div class="mt-12 grid gap-x-10 md:grid-cols-2 lg:grid-cols-3">
                        @foreach ($vehicles as $vehicle)
                            <x-vehicle-card :vehicle="$vehicle" :number="$loop->iteration" />
                        @endforeach
                    </div>
                @else
                    <div class="my-28 border-y border-border py-16 text-center">
                        <h2 class="font-display text-5xl uppercase">No machines found.</h2>
                        <a href="{{ route('vehicles.index') }}" class="text-link mt-7" data-filter-reset>Reset the archive</a>
                    </div>
                @endif
            @endfragment
        </div>
    </div>
</section>
