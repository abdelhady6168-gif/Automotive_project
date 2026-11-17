{{--
    Site header + mobile navigation sheet (concept: components/layout/Header.tsx).
    Class names are copied from the concept so the result matches exactly.

    $categories: the three collections (from SiteNavigationComposer via the layout).
--}}
@props(['categories'])

@php
    // Menu entries, built once and shared by the desktop dropdowns and the mobile sheet.
    $categoryLinks = $categories
        ->map(fn ($category) => ['label' => $category->name, 'url' => route('categories.show', $category)])
        ->all();
    $vehicleLinks = [...$categoryLinks, ['label' => 'View All Vehicles', 'url' => route('vehicles.index')]];
@endphp

<header class="fixed inset-x-0 top-0 z-50 border-b border-white/10 bg-[#0c0c0c]/72 backdrop-blur-md">
    <div class="page-shell grid h-18 grid-cols-[1fr_auto] items-center lg:grid-cols-[1fr_2fr_1fr]">
        <x-site.wordmark :href="route('home')" class="w-fit" aria-label="Automotive home" />

        {{-- Desktop navigation (1024px and wider) --}}
        <nav class="hidden items-center justify-center gap-7 lg:flex" aria-label="Primary">
            <a href="{{ route('home') }}" @class(['nav-link', 'active' => request()->routeIs('home')])>Home</a>
            <x-site.nav-dropdown label="Categories" :links="$categoryLinks" :active="request()->routeIs('categories.*')" />
            <a href="{{ route('manufacturers.show', 'porsche') }}" @class(['nav-link', 'active' => request()->routeIs('manufacturers.*')])>Manufacturers</a>
            <x-site.nav-dropdown label="Vehicles" :links="$vehicleLinks" :active="request()->routeIs('vehicles.*')" :highlight-last="true" />
            <button type="button" class="nav-link" data-dialog-open="compare-dialog">Compare</button>
            <a class="nav-link" href="{{ route('home') }}#about">About Us</a>
        </nav>

        <div class="flex items-center justify-end gap-1">
            <button type="button" class="icon-button" data-dialog-open="search-dialog" aria-label="Search the collection">
                <x-icon name="search" :size="18" :stroke-width="1.6" />
            </button>
            <button type="button" class="icon-button lg:hidden" data-dialog-open="mobile-menu" aria-label="Open menu">
                <x-icon name="menu" :size="20" :stroke-width="1.6" />
            </button>
        </div>
    </div>
</header>

{{-- Mobile navigation sheet (below 1024px). A native <dialog>: see resources/js/site/dialogs.js. --}}
<dialog id="mobile-menu" class="site-dialog lg:hidden" aria-label="Navigation" data-lock-scroll data-close-at-desktop>
    <div class="h-full overflow-y-auto bg-charcoal px-6 py-5">
        <div class="flex items-center justify-between">
            <x-site.wordmark />
            <button type="button" class="icon-button" data-dialog-close aria-label="Close menu">
                <x-icon name="x" />
            </button>
        </div>
        <nav class="mt-20 flex flex-col" aria-label="Mobile primary">
            <a href="{{ route('home') }}" class="mobile-nav-link"><span>01</span>Home</a>
            <x-site.mobile-nav-group index="02" label="Categories" :links="$categoryLinks" />
            <a href="{{ route('manufacturers.show', 'porsche') }}" class="mobile-nav-link"><span>03</span>Manufacturers</a>
            <x-site.mobile-nav-group index="04" label="Vehicles" :links="$vehicleLinks" />
            <button type="button" class="mobile-nav-link text-left" data-dialog-close data-dialog-open="compare-dialog"><span>05</span>Compare</button>
            <a class="mobile-nav-link" href="{{ route('home') }}#about" data-dialog-close><span>06</span>About Us</a>
        </nav>
    </div>
</dialog>
