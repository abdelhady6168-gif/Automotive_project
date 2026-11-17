{{--
    Full-screen search (concept: components/search/SearchOverlay.tsx).
    Results are fetched from route('search') as the visitor types and rendered
    by resources/js/site/search.js into [data-search-results].
--}}
<dialog id="search-dialog" class="site-dialog" aria-label="Search collection"
        data-lock-scroll data-search-url="{{ route('search') }}">
    <div class="h-full overflow-y-auto bg-[#0d0d0d]/98">
        <div class="page-shell py-6">
            <div class="flex justify-end">
                <button type="button" class="icon-button" data-dialog-close aria-label="Close search">
                    <x-icon name="x" />
                </button>
            </div>
            <div class="mx-auto mt-12 max-w-4xl">
                <p class="tech-label text-red">Search the collection</p>
                <div class="mt-5 flex items-center gap-4 border-b border-white/30 py-4">
                    <x-icon name="search" class="text-muted" />
                    <input type="text" data-search-input
                           class="w-full bg-transparent font-display text-3xl uppercase outline-none md:text-5xl"
                           placeholder="Manufacturer or model" aria-label="Search manufacturer or model"
                           autocomplete="off" maxlength="100">
                </div>
                {{-- Filled by search.js. Each row: <a class="search-row"> number · manufacturer · model · Explore --}}
                <div class="mt-10" data-search-results></div>
            </div>
        </div>
    </div>
</dialog>
