{{-- 01 / A machine with a clear idea. Background colour and eyebrow depend on the vehicle's tone. --}}
<section class="{{ $tone->surfaceClass() }} py-28 md:py-40">
    <div class="page-shell grid gap-14 lg:grid-cols-[.75fr_1.25fr]">
        <x-section-title index="01" :eyebrow="$tone->label()" title="A machine with a" italic="clear idea." />
        <x-reveal>
            <p class="font-serif text-3xl leading-[1.12] text-white/90 md:text-5xl">{{ $vehicle->descriptor }}</p>
            <p class="mt-8 max-w-2xl text-sm leading-7 text-muted">{{ $vehicle->design_text }}</p>
        </x-reveal>
    </div>
</section>
