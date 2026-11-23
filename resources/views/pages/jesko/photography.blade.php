{{-- 11 / Exterior photography: every exterior photograph; the first one spans both columns. --}}
<section class="py-28 md:py-40">
    <div class="page-shell">
        <p class="tech-label text-red">11 / Exterior photography</p>
        <div class="mt-10 grid gap-2 md:grid-cols-2">
            @forelse ($vehicle->exteriorImages as $image)
                <x-vehicle-image-figure :image="$image"
                    :class="$loop->first ? 'min-h-[52vw] md:col-span-2 md:min-h-[720px]' : 'min-h-[48vw] md:min-h-[520px]'" />
            @empty
                {{-- Never replaced by another car's photograph. --}}
                <div class="md:col-span-2">
                    <x-vehicle-photography-notice :model="$vehicle->generation" type="exterior" />
                </div>
            @endforelse
        </div>
    </div>
</section>
