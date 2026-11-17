{{-- 2. "01 / The collection" — introduction text, then the green panel beside the grayscale detail photograph. --}}
<section id="introduction" class="bg-charcoal py-28 md:py-44">
    <div class="page-shell">
        <div class="grid gap-14 lg:grid-cols-[1.1fr_.9fr] lg:items-end">
            <x-reveal>
                <x-section-title index="01" eyebrow="The collection"
                                 title="More than machines. A reflection of" italic="human ambition." />
            </x-reveal>
            <x-reveal :delay="0.12" class="lg:pb-3">
                <p class="max-w-xl font-serif text-2xl leading-9 text-white/80 md:text-3xl md:leading-11">
                    Automotive progress is never only mechanical. It is cultural: a
                    record of what we value, what we risk and how far we are
                    prepared to go.
                </p>
                {{-- The two numbers come from the database (HomeController). --}}
                <p class="mt-8 max-w-lg text-sm leading-7 text-muted">
                    This exhibition brings together {{ $vehicleCount }} vehicles from {{ $manufacturerCount }}
                    manufacturers—each selected for the clarity of its idea and the
                    conviction of its execution.
                </p>
            </x-reveal>
        </div>
        <x-reveal class="mt-20 grid min-h-[55vw] grid-cols-[1fr_1.5fr] overflow-hidden md:mt-28 md:min-h-[620px]">
            <div class="bg-green p-7 md:p-12">
                <span class="tech-label text-red">Material / Light / Form</span>
            </div>
            <img src="{{ asset('images/backgrounds/detail.jpg') }}"
                 alt="Close automotive material and lighting study"
                 class="h-full w-full object-cover grayscale">
        </x-reveal>
    </div>
</section>
