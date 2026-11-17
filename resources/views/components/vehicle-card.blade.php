{{--
    One vehicle in a collection grid (concept: components/vehicles/VehicleCard.tsx).
    Reused by the vehicle directory in a later stage.

    <x-vehicle-card :vehicle="$vehicle" :number="$loop->iteration" />

    $vehicle: a Vehicle model with its manufacturer loaded (VehicleService does this).
    $number:  position in the current list, shown as "01", "02", …
--}}
@props(['vehicle', 'number'])

<a href="{{ route('vehicles.show', $vehicle) }}">
    <article class="group relative grid min-h-72 grid-rows-[auto_1fr_auto] overflow-hidden border-t border-border py-7 md:min-h-80">
        <div class="flex items-center justify-between">
            <span class="tech-label text-red">{{ str_pad($number, 2, '0', STR_PAD_LEFT) }}</span>
            <span class="tech-label text-muted">Experience live</span>
        </div>
        <div class="self-center">
            <p class="tech-label mb-3 text-muted">{{ $vehicle->manufacturer->name }}</p>
            <h3 class="font-display text-4xl font-medium uppercase leading-[.85] transition-transform duration-500 group-hover:translate-x-2 md:text-5xl">
                {{ $vehicle->model }}
            </h3>
            <p class="mt-5 max-w-xs text-sm leading-6 text-muted">{{ $vehicle->descriptor }}</p>
        </div>
        <div class="grid grid-cols-3 gap-3 border-t border-border pt-5">
            <div>
                <span class="tech-label block text-muted">Power</span>
                <strong class="mt-2 block font-display text-xl">{{ $vehicle->power }}</strong>
            </div>
            <div>
                <span class="tech-label block text-muted">0–60</span>
                <strong class="mt-2 block font-display text-xl">{{ $vehicle->acceleration }}</strong>
            </div>
            <div>
                <span class="tech-label block text-muted">V Max</span>
                <strong class="mt-2 block font-display text-xl">{{ $vehicle->top_speed }}</strong>
            </div>
        </div>
        {{-- Red arrow that fades in while the card is hovered. --}}
        <x-icon name="arrow-up-right" class="absolute right-0 top-24 text-red opacity-0 transition-opacity group-hover:opacity-100" />
    </article>
</a>
