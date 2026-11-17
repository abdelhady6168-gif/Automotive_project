{{--
    Section heading (concept: components/editorial/SectionTitle.tsx):
    red number, short rule, eyebrow label, serif title with an optional red italic ending.

    <x-section-title index="01" eyebrow="The collection" title="More than machines." italic="human ambition." />
--}}
@props(['index', 'eyebrow', 'title', 'italic' => null])

<div {{ $attributes->merge(['class' => 'section-title']) }}>
    <div class="tech-label flex items-center gap-3 text-muted">
        <span class="text-red">{{ $index }}</span>
        <span class="h-px w-8 bg-border"></span>
        {{ $eyebrow }}
    </div>
    <h2 class="editorial-title mt-6 max-w-[16ch]">
        {{ $title }} @if ($italic)<em class="text-red">{{ $italic }}</em>@endif
    </h2>
</div>
