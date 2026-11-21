{{--
    5. "03 / The collection": this manufacturer's vehicles (from VehicleService,
    in curated order) as the shared vehicle cards, then the return link.
--}}
<section class="bg-charcoal py-28 md:py-40">
    <div class="page-shell">
        <x-section-title index="03" eyebrow="The collection" :title="$page->collection_title" :italic="$page->collection_title_emphasis" />
        <div class="mt-16 grid gap-x-10 md:grid-cols-3">
            @foreach ($vehicles as $vehicle)
                <x-vehicle-card :vehicle="$vehicle" :number="$loop->iteration" />
            @endforeach
        </div>
        {{-- Left out if the page has no return collection (return_category_id is nullable). --}}
        @if ($page->returnCategory)
            <a href="{{ route('categories.show', $page->returnCategory) }}" class="text-link mt-16">{{ $page->return_link_text }}</a>
        @endif
    </div>
</section>
