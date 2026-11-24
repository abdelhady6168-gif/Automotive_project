{{-- Hero: first exterior photograph, "Manufacturer / generation", the model name, headline and three figures. --}}
<section class="relative min-h-[100svh] overflow-hidden bg-black">
    @if ($heroImage)
        {{--
            The photograph is the hero's BACKGROUND, behind the gradients and the text.
            The shared figure component always adds the class `relative`, and in the
            compiled CSS `.relative` wins over `.absolute`; so `absolute!` (Tailwind's
            "important" form) is needed here. Without it the photograph took up its own
            space and pushed the title below the first screen (Stage 7C-4).
            [&>figcaption]:z-10 keeps the photo credit above the hero's bottom gradient,
            which would otherwise cover it completely.
        --}}
        <x-vehicle-image-figure :image="$heroImage" :eager="true" class="absolute! inset-0 h-full [&>figcaption]:z-10" />
    @else
        <div class="absolute inset-0 [background:radial-gradient(circle_at_68%_38%,#3b1414_0%,#111_28%,#050505_68%)]"></div>
    @endif
    <div class="pointer-events-none absolute inset-0 bg-[linear-gradient(90deg,rgba(0,0,0,.9)_0%,rgba(0,0,0,.42)_56%,rgba(0,0,0,.7)_100%)]"></div>
    <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-charcoal via-transparent to-black/40"></div>

    <div class="page-shell relative flex min-h-[100svh] items-end pb-14 pt-32 md:pb-20">
        <div class="w-full">
            {{-- <!-- --> splits the text as React did, so the letters line up identically. --}}
            <p class="tech-label flex items-center gap-3 text-red"><span class="h-px w-9 bg-red"></span>{{ $vehicle->manufacturer->name }}<!-- --> / <!-- -->{{ $vehicle->generation }}</p>
            <h1 class="mt-8 max-w-[11ch] text-[clamp(5rem,14vw,14rem)] uppercase leading-[.72] tracking-[-.05em] {{ $tone->titleClass() }}">{{ $vehicle->model }}</h1>
            <div class="mt-10 grid gap-8 border-t border-white/25 pt-6 md:grid-cols-[1.25fr_.75fr] md:items-end">
                <p class="max-w-3xl font-serif text-3xl leading-[1.05] md:text-5xl">{{ $vehicle->headline }}</p>
                <div class="grid grid-cols-3 gap-4">
                    @foreach (['Power' => $vehicle->power, '0–60' => $vehicle->acceleration, 'V Max' => $vehicle->top_speed] as $label => $value)
                        <div>
                            <span class="tech-label text-muted">{{ $label }}</span>
                            <strong class="mt-2 block font-display text-2xl">{{ $value }}</strong>
                        </div>
                    @endforeach
                </div>
            </div>
            @if (! $heroImage)
                <p class="tech-label mt-8 text-muted">Exterior hero photography pending authenticity review</p>
            @endif
        </div>
    </div>
</section>
