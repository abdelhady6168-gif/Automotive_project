{{-- 05 / Exterior gallery: exterior photographs from the 4th on; the first one spans both columns. Left out when there are none. --}}
@if ($exteriorGallery->isNotEmpty())
    <section class="py-28 md:py-40">
        <div class="page-shell">
            <p class="tech-label text-red">05 / Exterior gallery</p>
            <div class="mt-10 grid gap-2 md:grid-cols-2">
                @foreach ($exteriorGallery as $image)
                    <x-vehicle-image-figure :image="$image"
                        :class="$loop->first ? 'min-h-[48vw] md:col-span-2 md:min-h-[720px]' : 'min-h-[48vw] md:min-h-[520px]'" />
                @endforeach
            </div>
        </div>
    </section>
@endif
