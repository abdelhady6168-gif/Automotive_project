{{--
    Admin Panel page shell. Separate from the public layout (layouts/app):
    no public header, footer, search or comparison dialog.

    <x-layouts.admin title="Dashboard"> …page content… </x-layouts.admin>
    <x-layouts.admin title="Sign in" :sidebar="false"> …                    (login, error pages)
    <x-layouts.admin title="Sign up" :sidebar="false" brand="Automotive">  (public sign-in / sign-up pages)

    Assets (Vite): the public app.css supplies the site's colours, fonts and
    shared classes; admin.css and admin.js add the Admin Panel's own styles
    and scripts. The public app.js is deliberately not loaded here.
--}}
@props(['title' => null, 'sidebar' => true, 'brand' => 'Automotive Admin'])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title.' — ' : '' }}{{ $brand }}</title>
    <meta name="robots" content="noindex, nofollow">
    @vite(['resources/css/app.css', 'resources/css/admin.css', 'resources/js/admin.js'])
</head>
<body>
    <a class="skip-link" href="#main">Skip to content</a>
    @if ($sidebar)
        <div class="admin-shell bg-charcoal text-white">
            <x-admin.sidebar />
            <main id="main" class="admin-main">
                <x-admin.flash />
                {{ $slot }}
            </main>
        </div>
    @else
        <main id="main" class="min-h-screen bg-charcoal text-white">
            {{ $slot }}
        </main>
    @endif
</body>
</html>
