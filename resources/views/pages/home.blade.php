{{--
    Homepage (concept: src/pages/HomePage.tsx).

    Each section lives in its own file in resources/views/pages/home/, in the
    concept's order. @include shares this view's variables with the section
    files, so $categories, $manufacturers, $vehicleCount and $manufacturerCount
    (from HomeController) are available inside them.
--}}
<x-layouts.app>
    @include('pages.home.hero')
    @include('pages.home.introduction')
    @include('pages.home.collections')
    @include('pages.home.manufacturers')
    @include('pages.home.featured-experience')
    @include('pages.home.about')
    @include('pages.home.closing')
</x-layouts.app>
