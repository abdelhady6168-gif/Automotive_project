{{--
    3. "02 / Six moments": the milestones, one row each, on the green background.
    Each row fades in on its own; on phones the number, year and text stack.
--}}
<section class="border-y border-border bg-green py-28 md:py-40">
    <div class="page-shell">
        <x-section-title index="02" :eyebrow="$page->timeline_eyebrow" :title="$page->timeline_title" :italic="$page->timeline_title_emphasis" />
        <div class="mt-20 border-t border-border">
            @foreach ($milestones as $milestone)
                <x-reveal class="grid gap-5 border-b border-border py-8 md:grid-cols-[.2fr_.6fr_1fr] md:items-baseline">
                    {{-- "01" … "06". The <!-- --> marker splits the text as React did ("0", "1"),
                         so the letters are positioned identically. --}}
                    <span class="tech-label text-red">0<!-- -->{{ $loop->iteration }}</span>
                    <span class="font-display text-5xl font-semibold">{{ $milestone->year }}</span>
                    <div>
                        <h3 class="font-serif text-3xl">{{ $milestone->title }}</h3>
                        <p class="mt-3 max-w-xl text-sm leading-7 text-muted">{{ $milestone->description }}</p>
                    </div>
                </x-reveal>
            @endforeach
        </div>
    </div>
</section>
