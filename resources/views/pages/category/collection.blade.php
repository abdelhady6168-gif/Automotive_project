{{--
    Filter bar + vehicle grid.

    The filter bar is a normal GET form, so it works without JavaScript: pressing
    Enter (or "Apply", shown only when JavaScript is off) reloads the page with
    ?q=…&maker=…&sort=… in the URL, and CategoryController filters on the server.

    With JavaScript, resources/js/site/collection-filters.js sends the same
    request in the background as you type or choose, and swaps in only the
    part between @fragment and @endfragment (no full page reload).
--}}
<section class="bg-charcoal py-20 md:py-28">
    <div class="page-shell">
        <form method="get" action="{{ route('categories.show', $category) }}"
              class="grid gap-5 border-y border-border py-5 lg:grid-cols-[1fr_auto_auto]"
              data-collection-filters>
            <label class="flex items-center gap-3 border-b border-border pb-4 lg:border-0 lg:pb-0">
                <x-icon name="search" :size="16" class="text-red" />
                <span class="sr-only">Search models</span>
                <input name="q" value="{{ $filters->getSearchTerm() }}" maxlength="100" autocomplete="off"
                       class="w-full bg-transparent text-sm outline-none placeholder:text-muted"
                       placeholder="Search this collection">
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
                <div class="mt-10 flex justify-between">
                    {{-- <!-- --> splits the text exactly as React did, so letters line up identically. --}}
                    <p class="tech-label text-muted">{{ $vehicles->count() }}<!-- --> vehicles / <!-- -->{{ $collectionSize }}<!-- --> in collection</p>
                    @if ($filters->isCustomised())
                        <a href="{{ route('categories.show', $category) }}" class="tech-label text-red" data-filter-reset>Reset filters</a>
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
                        <a href="{{ route('categories.show', $category) }}" class="text-link mt-7" data-filter-reset>Reset the collection</a>
                    </div>
                @endif
            @endfragment
        </div>
    </div>
</section>
