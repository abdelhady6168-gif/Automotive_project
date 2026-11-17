{{-- 5. "Featured experience / 01" — "Beyond the limit." over the night-track photograph; links to the Jesko study. --}}
<section class="relative overflow-hidden bg-black py-28 md:py-44">
    <img src="{{ asset('images/backgrounds/porsche-track.jpg') }}"
         alt="Porsche in motion on a circuit at night"
         class="absolute inset-0 h-full w-full object-cover opacity-35">
    <div class="absolute inset-0 bg-gradient-to-r from-black via-black/60 to-transparent"></div>

    <div class="page-shell relative">
        <p class="tech-label text-red">Featured experience / 01</p>
        <h2 class="display-title mt-10 max-w-5xl">
            Beyond
            <br>
            the limit.
        </h2>
        <div class="mt-12 grid gap-8 md:grid-cols-2 md:items-end">
            <p class="max-w-lg text-sm leading-7 text-white/70">
                Enter the Jesko study—an asset-transparent prototype for the
                collection’s scroll-directed vehicle films.
            </p>
            <div class="md:text-right">
                <a href="{{ route('vehicles.show', 'koenigsegg-jesko') }}" class="text-link">
                    Enter the experience <x-icon name="arrow-up-right" :size="14" class="ml-3" />
                </a>
            </div>
        </div>
    </div>
</section>
