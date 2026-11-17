{{--
    One expandable group in the mobile sheet (concept: MobileDropdown in Header.tsx).
    Uses native <details>/<summary>, as the concept does.
--}}
@props(['index', 'label', 'links'])

<details class="group border-b border-white/10">
    <summary class="mobile-nav-link site-summary cursor-pointer list-none">
        <span>{{ $index }}</span>
        <span class="flex flex-1 items-center justify-between">
            {{ $label }}
            <x-icon name="chevron-down" :size="18" class="transition-transform group-open:rotate-180" />
        </span>
    </summary>
    <div class="mb-5 ml-10 border-l border-red/40 pl-5">
        @foreach ($links as $link)
            <a href="{{ $link['url'] }}" class="block py-3 text-xs uppercase tracking-[.16em] text-white/65 transition-colors hover:text-white">
                {{ $link['label'] }}
            </a>
        @endforeach
    </div>
</details>
