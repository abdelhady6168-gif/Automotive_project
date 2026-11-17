{{-- 1. Hero — "Engineered to Inspire." Full-screen studio photograph under two gradients. --}}
<section class="relative min-h-[100svh] overflow-hidden bg-black">
    <img src="{{ asset('images/backgrounds/porsche-dark.jpg') }}"
         alt="Porsche photographed in a dark studio"
         class="absolute inset-0 h-full w-full object-cover object-[62%_center] opacity-80">
    {{-- Darkens the left (behind the text) and right edges. --}}
    <div class="absolute inset-0 bg-[linear-gradient(90deg,rgba(0,0,0,.84)_0%,rgba(0,0,0,.32)_54%,rgba(0,0,0,.62)_100%)]"></div>
    {{-- Fades the bottom into the next section's charcoal background. --}}
    <div class="absolute inset-0 bg-[linear-gradient(0deg,#171717_0%,transparent_28%)]"></div>

    <div class="page-shell relative flex min-h-[100svh] items-end pb-20 pt-32 md:items-center md:pb-0">
        <x-reveal class="max-w-5xl">
            <p class="tech-label mb-7 flex items-center gap-3 text-white/70">
                <span class="h-px w-10 bg-red"></span> Digital automotive exhibition
            </p>
            <h1 class="font-display text-[clamp(4.7rem,13vw,13rem)] font-semibold uppercase leading-[.72] tracking-[-.045em]">
                Engineered to
                <br>
                <span class="font-serif font-normal italic text-red">Inspire.</span>
            </h1>
            <p class="mt-8 max-w-xl text-sm leading-7 text-white/70 md:text-base">
                A collection of extraordinary machines, where design, engineering
                and performance converge.
            </p>
        </x-reveal>
        <a href="#introduction"
           class="absolute bottom-7 right-0 hidden items-center gap-4 text-[10px] uppercase tracking-[.18em] text-muted md:flex">
            Scroll to enter <x-icon name="arrow-down" :size="14" class="text-red" />
        </a>
    </div>
</section>
