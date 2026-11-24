{{--
    4. "03 / Eleven manufacturers" — numbered list from the manufacturers table.
    Manufacturers with their own page (has_page, currently only Porsche) are links;
    the others are shown muted with "Archive expansion".
--}}
<section class="bg-charcoal py-28 md:py-40">
    <div class="page-shell">
        <div class="grid gap-12 lg:grid-cols-[.75fr_1.25fr]">
            <x-section-title index="03" :eyebrow="$manufacturerCountWord.' manufacturers'" title="Ideas with a" italic="signature." />

            <div class="border-t border-border">
                @foreach ($manufacturers as $manufacturer)
                    @php($number = str_pad($loop->iteration, 2, '0', STR_PAD_LEFT)) {{-- 1 → "01" --}}

                    @if ($manufacturer->has_page)
                        <a href="{{ route('manufacturers.show', $manufacturer) }}"
                           class="group grid grid-cols-[2.4rem_1fr_auto] items-center border-b border-border py-5">
                            <span class="tech-label text-red">{{ $number }}</span>
                            <span class="font-display text-3xl uppercase group-hover:text-red md:text-5xl">{{ $manufacturer->name }}</span>
                            <x-icon name="arrow-up-right" :size="18" />
                        </a>
                    @else
                        <div class="grid grid-cols-[2.4rem_1fr_auto] items-center border-b border-border py-5 text-muted">
                            <span class="tech-label text-red">{{ $number }}</span>
                            <span class="font-display text-3xl uppercase md:text-5xl">{{ $manufacturer->name }}</span>
                            <span class="tech-label hidden sm:block">Archive expansion</span>
                        </div>
                    @endif
                @endforeach
            </div>
        </div>
    </div>
</section>
