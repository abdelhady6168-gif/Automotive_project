{{-- 2. "01 / Origin": section title beside two paragraphs that fade in. --}}
<section class="py-28 md:py-40">
    <div class="page-shell grid gap-14 lg:grid-cols-[.8fr_1.2fr]">
        <x-section-title index="01" eyebrow="Origin" :title="$page->origin_title" :italic="$page->origin_title_emphasis" />
        <x-reveal>
            <p class="font-serif text-3xl leading-10 text-white/85 md:text-5xl md:leading-[1.08]">{{ $page->origin_lead }}</p>
            <p class="mt-9 max-w-2xl text-sm leading-7 text-muted">{{ $page->origin_body }}</p>
        </x-reveal>
    </div>
</section>
