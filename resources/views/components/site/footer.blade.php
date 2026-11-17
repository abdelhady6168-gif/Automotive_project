{{--
    Site footer (concept: components/layout/Footer.tsx).
    Credits come from config/site_media.php (the six atmosphere photographs).
--}}
@props(['categories', 'collectionSize'])

@php
    // The concept's footer link labels for each collection.
    $collectionLabels = ['luxury' => 'Luxury collection', 'sports' => 'Sports collection', 'pickup-trucks' => 'Pickup collection'];
@endphp

<footer class="border-t border-border bg-[#0d0d0d]">
    <div class="page-shell py-16 md:py-24">
        <div class="grid gap-12 border-b border-border pb-14 md:grid-cols-[1.5fr_1fr_1fr]">
            <div>
                <x-site.wordmark as="div" />
                <p class="mt-5 max-w-md text-sm leading-7 text-muted">
                    An independent digital exhibition celebrating the engineering,
                    culture and form of exceptional machines.
                </p>
            </div>
            <div>
                <div class="tech-label text-white">Explore</div>
                <div class="mt-5 flex flex-col gap-3 text-sm text-muted">
                    @foreach ($categories as $category)
                        <a href="{{ route('categories.show', $category) }}">{{ $collectionLabels[$category->slug] ?? $category->name }}</a>
                    @endforeach
                    <a href="{{ route('vehicles.show', 'koenigsegg-jesko') }}">Jesko study</a>
                </div>
            </div>
            <div>
                <div class="tech-label text-white">Collection / {{ $collectionSize }}</div>
                <p class="mt-5 text-sm leading-7 text-muted">
                    Every registered vehicle now has an individual editorial route.
                    Verified photography continues to expand as exact-generation
                    assets are sourced.
                </p>
            </div>
        </div>
        <details class="group py-7 text-xs text-muted">
            <summary class="site-summary cursor-pointer list-none font-medium uppercase tracking-[.16em] text-white">
                Image credits +
            </summary>
            <div class="mt-5 grid gap-3 md:grid-cols-2">
                {{-- The <!-- --> markers split the line into the same five text nodes React
                     produced in the concept, so the browser positions every glyph identically. --}}
                @foreach (config('site_media.credits') as $credit)
                    <p>{{ $credit['creator'] }}<!-- --> / <!-- -->{{ $credit['source_name'] }}<!-- --> — <!-- -->{{ $credit['subject'] }}</p>
                @endforeach
            </div>
        </details>
        <div class="flex flex-col gap-3 border-t border-border pt-7 text-[11px] uppercase tracking-[.14em] text-muted sm:flex-row sm:justify-between">
            <span>© 2026 Automotive Exhibition</span>
            <span>Design. Engineering. Motion.</span>
        </div>
    </div>
</footer>
