{{--
    One vehicle photograph with its credit (concept: components/vehicles/VehicleImageFigure.tsx).

    <x-vehicle-image-figure :image="$image" class="min-h-[54vw] md:min-h-[680px]" />

    $image: a VehicleImage (path, alt, creator, license, source_name, source_url).
    $eager: true for the hero photograph (load it first instead of lazily).

    The credit shows the real source from the database ("Wikimedia Commons" or
    "Unsplash"). (The concept printed "Wikimedia Commons" for every photograph.)

    If the image file cannot be loaded, resources/js/site/image-fallback.js swaps
    the figure for the <template> below, as the concept does.
--}}
@props(['image', 'eager' => false])

<figure {{ $attributes->merge(['class' => 'group relative overflow-hidden bg-black']) }} data-image-figure>
    <img src="{{ asset($image->path) }}" alt="{{ $image->alt }}"
         loading="{{ $eager ? 'eager' : 'lazy' }}" fetchpriority="{{ $eager ? 'high' : 'auto' }}"
         class="h-full w-full object-cover transition-transform duration-1000 group-hover:scale-[1.015]">
    <figcaption class="absolute inset-x-0 bottom-0 flex flex-col gap-1 bg-gradient-to-t from-black/90 to-transparent px-5 pb-4 pt-16 text-[9px] uppercase tracking-[.12em] text-white/65 sm:flex-row sm:justify-between">
        <span>{{ $image->creator }}</span>
        {{-- <!-- --> splits the text as React did ("CC BY-SA 4.0", " / Wikimedia Commons"). --}}
        <a href="{{ $image->source_url }}" target="_blank" rel="noreferrer" class="pointer-events-auto hover:text-white">{{ $image->license }}<!-- --> / {{ $image->source_name }}</a>
    </figcaption>

    {{-- Shown instead of the figure only if the photograph fails to load. --}}
    <template data-image-fallback>
        <div class="grid min-h-80 place-items-center border border-border bg-[#101010] p-8 text-center {{ $attributes->get('class') }}">
            <div>
                <x-icon name="image-off" :stroke-width="1.2" class="mx-auto text-red" />
                <p class="tech-label mt-5 text-muted">Source image unavailable</p>
                <a class="text-link mt-5" href="{{ $image->source_url }}" target="_blank" rel="noreferrer">Review source record</a>
            </div>
        </div>
    </template>
</figure>
