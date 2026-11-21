{{--
    1. Hero: full-screen photograph, "Manufacturer / 02", the name, the tagline and three facts.
    The number is the manufacturer's position in the curated list (sort_order).
--}}
@php
    $facts = [
        'Founded' => $manufacturer->founded_year,
        'Founder' => $manufacturer->founder,
        'Home' => $manufacturer->home_city,
    ];
@endphp

<section class="relative min-h-[100svh] overflow-hidden bg-black">
    <img src="{{ asset($page->hero_image_path) }}" alt="{{ $page->hero_image_alt }}"
         class="absolute inset-0 h-full w-full object-cover opacity-65">
    <div class="absolute inset-0 bg-gradient-to-t from-[#111] via-transparent to-black/70"></div>

    <div class="page-shell relative flex min-h-[100svh] items-end pb-16 pt-32">
        <div class="w-full">
            <p class="tech-label mb-6 text-red">Manufacturer / {{ str_pad($manufacturer->sort_order, 2, '0', STR_PAD_LEFT) }}</p>
            <h1 class="font-display text-[clamp(6rem,20vw,20rem)] font-semibold uppercase leading-[.68] tracking-[-.055em]">{{ $manufacturer->name }}</h1>
            <div class="mt-12 grid gap-8 border-t border-white/25 pt-6 md:grid-cols-[1.3fr_1fr]">
                <p class="max-w-xl font-serif text-2xl leading-8">{{ $page->tagline }}</p>
                <div class="grid grid-cols-3 gap-4">
                    @foreach ($facts as $label => $value)
                        <div>
                            <span class="tech-label text-muted">{{ $label }}</span>
                            <strong class="mt-2 block font-display text-xl uppercase">{{ $value }}</strong>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</section>
