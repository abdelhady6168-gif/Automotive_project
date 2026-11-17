{{--
    One desktop dropdown (concept: DesktopDropdown in Header.tsx).
    Opens on hover and on keyboard focus purely with CSS (group-hover / group-focus-within),
    exactly as in the concept.

    $links: [['label' => ..., 'url' => ...], ...]
    $highlightLast: the "View All Vehicles" entry gets a top rule and white text.
--}}
@props(['label', 'links', 'active' => false, 'highlightLast' => false])

<div class="group relative flex h-18 items-center">
    <button type="button" @class(['nav-link flex items-center gap-1.5', 'active' => $active]) aria-haspopup="true">
        {{ $label }}
        <x-icon name="chevron-down" :size="12" class="transition-transform group-hover:rotate-180 group-focus-within:rotate-180" />
    </button>
    <div class="invisible absolute left-1/2 top-full min-w-56 -translate-x-1/2 border border-white/10 bg-[#0c0c0c]/96 p-2 opacity-0 shadow-2xl backdrop-blur-xl transition-all duration-200 group-hover:visible group-hover:opacity-100 group-focus-within:visible group-focus-within:opacity-100">
        @foreach ($links as $link)
            <a href="{{ $link['url'] }}"
               @class([
                   'flex items-center justify-between border-white/10 px-4 py-3 text-[11px] uppercase tracking-[.16em] text-white/70 transition-colors hover:bg-white/5 hover:text-white',
                   'mt-1 border-t text-white' => $highlightLast && $loop->last,
               ])>
                {{ $link['label'] }}
                <span class="text-[9px] text-red">{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
            </a>
        @endforeach
    </div>
</div>
