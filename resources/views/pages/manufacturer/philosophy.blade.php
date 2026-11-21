{{--
    4. Design and engineering philosophy panels, then two photographs.
    The 1px lines between the panels and photographs are the bg-border colour
    showing through a 1px grid gap (gap-px).

    The large titles contain a line break, stored as a newline in the database
    ("Evolution,\nnot fashion."). e() escapes the text first (so it is safe),
    then nl2br() turns the newline into <br>; {!! !!} prints that HTML unescaped.
--}}
<section class="py-28 md:py-40">
    <div class="page-shell">
        <div class="grid gap-px bg-border lg:grid-cols-2">
            <article class="bg-[#111] p-8 md:p-14">
                <p class="tech-label text-red">Design philosophy</p>
                <h2 class="mt-8 font-display text-6xl uppercase leading-[.85] md:text-8xl">{!! nl2br(e($page->design_title)) !!}</h2>
                <p class="mt-9 max-w-lg text-sm leading-7 text-muted">{{ $page->design_text }}</p>
            </article>
            <article class="bg-[#111] p-8 md:p-14">
                <p class="tech-label text-red">Engineering philosophy</p>
                <h2 class="mt-8 font-display text-6xl uppercase leading-[.85] md:text-8xl">{!! nl2br(e($page->engineering_title)) !!}</h2>
                <p class="mt-9 max-w-lg text-sm leading-7 text-muted">{{ $page->engineering_text }}</p>
            </article>
        </div>
        <div class="mt-px grid gap-px bg-border md:grid-cols-[1.35fr_.65fr]">
            <img src="{{ asset($page->gallery_image_path) }}" alt="{{ $page->gallery_image_alt }}"
                 class="h-[55vw] max-h-[720px] w-full object-cover">
            <img src="{{ asset($page->detail_image_path) }}" alt="{{ $page->detail_image_alt }}"
                 class="h-[55vw] max-h-[720px] w-full object-cover grayscale">
        </div>
    </div>
</section>
