{{-- 06 / Interior gallery: interior photographs from the 2nd on; the first one spans both columns. Left out when there are none. --}}
@if ($interiorGallery->isNotEmpty())
    <section class="border-y border-border bg-[#101010] py-28 md:py-40">
        <div class="page-shell">
            <p class="tech-label text-red">06 / Interior gallery</p>
            <div class="mt-10 grid gap-2 md:grid-cols-2">
                @foreach ($interiorGallery as $image)
                    <x-vehicle-image-figure :image="$image"
                        :class="$loop->first ? 'min-h-[52vw] md:col-span-2 md:min-h-[720px]' : 'min-h-[48vw] md:min-h-[520px]'" />
                @endforeach
            </div>
        </div>
    </section>
@endif
