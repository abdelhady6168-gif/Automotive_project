{{-- Related / Koenigsegg: the vehicles listed in vehicle_experiences.related, then the way back. --}}
<section class="py-28 md:py-40">
    <div class="page-shell">
        <p class="tech-label text-red">Related / {{ $vehicle->manufacturer->name }}</p>
        <div class="mt-10 grid gap-px bg-border md:grid-cols-2">
            @foreach ($related as $item)
                <a href="{{ route('vehicles.show', $item['vehicle']) }}" class="group bg-charcoal p-8 md:p-14">
                    <span class="tech-label text-muted">0<!-- -->{{ $loop->iteration }}<!-- --> / Vehicle experience</span>
                    <h2 class="mt-12 font-display text-6xl uppercase">{{ $item['vehicle']->model }}</h2>
                    <p class="mt-5 max-w-md text-sm leading-7 text-muted">{{ $item['text'] }}</p>
                </a>
            @endforeach
        </div>
        <a class="text-link mt-14" href="{{ route('categories.show', $vehicle->category) }}">{{ $experience->return_link_text }}</a>
    </div>
</section>
