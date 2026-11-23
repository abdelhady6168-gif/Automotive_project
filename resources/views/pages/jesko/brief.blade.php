{{-- 09 / The brief: why the car carries its name. --}}
<section class="py-28 md:py-40">
    <div class="page-shell grid gap-14 lg:grid-cols-[.85fr_1.15fr]">
        <x-section-title index="09" eyebrow="The brief" :title="$experience->brief_title" :italic="$experience->brief_title_emphasis" />
        <x-reveal>
            <p class="font-serif text-3xl leading-10 text-white/85 md:text-5xl md:leading-[1.08]">{{ $experience->brief_lead }}</p>
            <p class="mt-9 max-w-2xl text-sm leading-7 text-muted">{{ $experience->brief_body }}</p>
        </x-reveal>
    </div>
</section>
