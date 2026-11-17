{{--
    Shared page shell (concept: src/app/RootLayout.tsx).

    Usage:  <x-layouts.app title="Optional page title"> ...page sections... </x-layouts.app>

    $navigationCategories and $collectionSize are supplied automatically by
    App\View\Composers\SiteNavigationComposer.
--}}
@props([
    'title' => null,
    'description' => 'A cinematic digital exhibition celebrating automotive engineering, design, performance and heritage.',
])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title.' — Automotive' : 'AUTOMOTIVE — The Cinematic Automotive Experience' }}</title>
    <meta name="description" content="{{ $description }}">
    {{-- The concept was configured not to be indexed by search engines. --}}
    <meta name="robots" content="noindex, nofollow">

    {{-- Marks JavaScript as available, so scroll-reveal content can start hidden
         without hiding it from visitors who have JavaScript turned off. --}}
    <script>document.documentElement.classList.add('js')</script>

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    {{-- Page-specific CSS/JS, added by individual pages with @push('page-assets'). --}}
    @stack('page-assets')
</head>
<body>
    <div class="min-h-screen bg-charcoal text-white">
        <a class="skip-link" href="#main">Skip to content</a>

        <x-site.header :categories="$navigationCategories" />

        <main id="main">
            {{ $slot }}
        </main>

        <x-site.footer :categories="$navigationCategories" :collection-size="$collectionSize" />

        <x-site.search-overlay />
        <x-site.compare-modal />
    </div>
</body>
</html>
