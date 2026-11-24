{{--
    3. "02 / Three disciplines" — one large linked card per category.
    Everything that differs between the cards (name, title, typeface, photograph)
    comes from the categories table, in sort_order.
--}}
<section class="bg-[#101010] py-28 md:py-40">
    <div class="page-shell">
        <x-section-title index="02" :eyebrow="$categoryCountWord.' disciplines'" title="Curated by" italic="character." />

        <div class="mt-20 space-y-6">
            @foreach ($categories as $category)
                <x-reveal>
                    <a href="{{ route('categories.show', $category) }}"
                       class="group relative grid min-h-[72vh] overflow-hidden border border-border md:min-h-[680px] md:grid-cols-[.7fr_1.3fr]">
                        <div class="relative z-10 flex flex-col justify-between bg-black/90 p-7 md:p-12">
                            {{-- $loop->iteration counts 1, 2, 3 as @foreach runs. The <!-- --> markers
                                 split the text into the same three pieces React produced ("0", "1",
                                 " / Collection"), so the letters are positioned identically. --}}
                            <span class="tech-label text-red">0<!-- -->{{ $loop->iteration }}<!-- --> / Collection</span>
                            <div>
                                <p class="tech-label mb-4 text-muted">{{ $category->name }}</p>
                                {{-- Luxury uses the serif typeface; the other two the condensed display face. --}}
                                <h3 @class([
                                    'max-w-[8ch] text-6xl uppercase leading-[.85] md:text-8xl',
                                    'font-serif' => $category->usesSerifTitles(),
                                    'font-display font-semibold' => ! $category->usesSerifTitles(),
                                ])>{{ $category->chapter_title }}</h3>
                                <span class="text-link mt-8">
                                    Explore collection <x-icon name="arrow-up-right" :size="14" class="ml-3" />
                                </span>
                            </div>
                        </div>
                        <div class="overflow-hidden">
                            <img src="{{ asset($category->hero_image_path) }}"
                                 alt="{{ $category->hero_image_alt }}"
                                 class="h-full w-full object-cover transition-transform duration-1000 group-hover:scale-[1.025]">
                        </div>
                    </a>
                </x-reveal>
            @endforeach
        </div>
    </div>
</section>
