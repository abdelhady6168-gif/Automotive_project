{{-- 07 / Continue exploring: up to three related vehicles (same manufacturer first, then same category). --}}
<section class="py-28 md:py-40">
    <div class="page-shell">
        <div class="flex items-end justify-between">
            <div>
                <p class="tech-label text-red">07 / Continue exploring</p>
                <h2 class="mt-6 font-display text-6xl uppercase leading-[.82] md:text-8xl">
                    Related
                    <br>
                    machines.
                </h2>
            </div>
            <a class="text-link hidden md:inline-flex" href="{{ route('categories.show', $vehicle->category) }}">Full collection</a>
        </div>
        <div class="mt-14 grid gap-px bg-border md:grid-cols-3">
            @foreach ($related as $relatedVehicle)
                <a href="{{ route('vehicles.show', $relatedVehicle) }}" class="group min-h-72 bg-charcoal p-7 md:min-h-96 md:p-10">
                    <div class="flex justify-between">
                        <span class="tech-label text-red">{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                        <x-icon name="arrow-up-right" :size="18" class="transition-transform group-hover:-translate-y-1 group-hover:translate-x-1" />
                    </div>
                    <div class="mt-20">
                        <p class="tech-label text-muted">{{ $relatedVehicle->manufacturer->name }}</p>
                        <h3 class="mt-4 font-display text-4xl uppercase leading-[.86] md:text-5xl">{{ $relatedVehicle->model }}</h3>
                        <p class="mt-5 text-xs leading-6 text-muted">{{ $relatedVehicle->descriptor }}</p>
                    </div>
                </a>
            @endforeach
        </div>
    </div>
</section>
