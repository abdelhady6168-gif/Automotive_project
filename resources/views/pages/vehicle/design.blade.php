{{-- 02 / Design + engineering: two texts, then exterior photographs 2 and 3 (or the photography notice). --}}
<section class="py-28 md:py-40">
    <div class="page-shell">
        <div class="grid gap-12 lg:grid-cols-[.7fr_1.3fr]">
            <div>
                <p class="tech-label text-red">02 / Design + engineering</p>
                <h2 class="mt-7 font-display text-6xl uppercase leading-[.85] md:text-8xl">
                    Form follows
                    <br>
                    the forces.
                </h2>
            </div>
            <div class="grid gap-8 md:grid-cols-2">
                <article class="border-t border-border pt-6">
                    <p class="tech-label text-muted">Exterior design</p>
                    <p class="mt-6 text-sm leading-7 text-white/75">{{ $vehicle->design_text }}</p>
                </article>
                <article class="border-t border-border pt-6">
                    <p class="tech-label text-muted">Engineering</p>
                    <p class="mt-6 text-sm leading-7 text-white/75">{{ $vehicle->engineering_text }}</p>
                </article>
            </div>
        </div>
        {{-- Two photographs sit side by side (wide + narrow); a single one spans the width. --}}
        <div @class(['mt-20 grid gap-2', 'md:grid-cols-[1.35fr_.65fr]' => $designImages->count() > 1])>
            @forelse ($designImages as $image)
                <x-vehicle-image-figure :image="$image" class="min-h-[54vw] md:min-h-[680px]" />
            @empty
                <x-vehicle-photography-notice :model="$vehicle->model" type="exterior" />
            @endforelse
        </div>
    </div>
</section>
