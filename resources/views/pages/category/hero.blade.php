{{--
    Category hero: photograph, title, headline, intro and the previous/next arrows.
    "category-enter" (components.css) plays the concept's entrance animation on load.
--}}
@php($number = str_pad($categoryNumber, 2, '0', STR_PAD_LEFT)) {{-- 1 → "01" --}}

<section class="category-enter relative min-h-[82svh] overflow-hidden">
    <img src="{{ asset($category->hero_image_path) }}" alt="{{ $category->hero_image_alt }}"
         class="absolute inset-0 h-full w-full object-cover opacity-55">
    <div class="absolute inset-0 bg-gradient-to-t from-charcoal via-black/25 to-black/55"></div>

    <div class="page-shell relative flex min-h-[82svh] items-end pb-14 pt-32 md:pb-20">
        <div class="grid w-full gap-10 lg:grid-cols-[1.4fr_.6fr] lg:items-end">
            <div>
                {{-- <!-- --> splits the text exactly as React did, so letters line up identically. --}}
                <p class="tech-label mb-7 text-red">Collection / <!-- -->{{ $number }}</p>
                {{-- Luxury uses the serif typeface; the others the condensed display face. --}}
                <h1 @class([
                    'font-serif font-normal' => $category->usesSerifTitles(),
                    'font-display font-semibold' => ! $category->usesSerifTitles(),
                    'max-w-[10ch] text-[clamp(4rem,11vw,11rem)] uppercase leading-[.78] tracking-[-.045em]',
                ])>{{ $category->name }}</h1>
                <p class="mt-8 max-w-3xl font-serif text-2xl leading-tight text-white/90 md:text-4xl lg:text-5xl">
                    {{ $category->headline }}
                </p>
            </div>
            <div class="lg:pb-2">
                <p class="max-w-md text-sm leading-7 text-white/70">{{ $category->intro }}</p>

                {{-- Previous / next collection (desktop only). The ends wrap around; see CategoryController. --}}
                <nav class="mt-9 hidden grid-cols-[1fr_auto_1fr] items-center border-y border-white/20 lg:grid"
                     aria-label="Browse vehicle categories">
                    <a href="{{ route('categories.show', $previousCategory) }}"
                       class="group flex min-h-16 items-center gap-3 pr-3 text-left"
                       aria-label="Previous category: {{ $previousCategory->name }}">
                        <x-icon name="arrow-left" :size="18" :stroke-width="1.25"
                                class="transition-transform duration-300 group-hover:-translate-x-1" />
                        <span class="hidden text-[10px] uppercase tracking-[.14em] text-white/65 sm:inline">{{ $previousCategory->name }}</span>
                    </a>
                    <span class="tech-label border-x border-white/20 px-4 text-white/45">{{ $number }}<!-- --> / {{ str_pad($categoryCount, 2, '0', STR_PAD_LEFT) }}</span>
                    <a href="{{ route('categories.show', $nextCategory) }}"
                       class="group flex min-h-16 items-center justify-end gap-3 pl-3 text-right"
                       aria-label="Next category: {{ $nextCategory->name }}">
                        <span class="hidden text-[10px] uppercase tracking-[.14em] text-white/65 sm:inline">{{ $nextCategory->name }}</span>
                        <x-icon name="arrow-right" :size="18" :stroke-width="1.25"
                                class="transition-transform duration-300 group-hover:translate-x-1" />
                    </a>
                </nav>
            </div>
        </div>
    </div>
</section>
