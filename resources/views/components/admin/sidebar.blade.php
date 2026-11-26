{{--
    Admin Panel sidebar: wordmark, navigation, the signed-in administrator and Sign out.

    Sections that later stages will build are listed but not linked
    (aria-disabled, "Soon"), so nothing leads to a missing page. Hiding or
    disabling links is not the security: every /admin route is protected
    on the server by the "auth" and "admin" middleware.
--}}
@php
    // route: the section's list page; active: which route names highlight it.
    $sections = [
        ['label' => 'Categories', 'route' => 'admin.categories.index', 'active' => 'admin.categories.*'],
        ['label' => 'Manufacturers', 'route' => 'admin.manufacturers.index', 'active' => 'admin.manufacturers.*'],
        ['label' => 'Vehicles', 'route' => 'admin.vehicles.index', 'active' => 'admin.vehicles.*'],
        ['label' => '3D models', 'route' => 'admin.models.index', 'active' => 'admin.models.*'],
        ['label' => 'Homepage content'],
    ];
    $admin = auth()->user();
@endphp

<aside class="admin-sidebar" aria-label="Admin Panel">
    <div class="px-6 pt-8 pb-10">
        <x-site.wordmark :href="route('admin.dashboard')" />
        <p class="tech-label mt-2 text-red">Admin Panel</p>
    </div>

    <nav aria-label="Admin navigation" class="flex-1">
        <a href="{{ route('admin.dashboard') }}" class="admin-nav-link"
           @if (request()->routeIs('admin.dashboard')) aria-current="page" @endif>Dashboard</a>

        <p class="tech-label mt-8 mb-2 px-6 text-white/35">Manage</p>
        @foreach ($sections as $section)
            @isset($section['route'])
                <a href="{{ route($section['route']) }}" class="admin-nav-link"
                   @if (request()->routeIs($section['active'])) aria-current="page" @endif>{{ $section['label'] }}</a>
            @else
                <span class="admin-nav-link" aria-disabled="true">
                    {{ $section['label'] }} <span class="text-[.55rem] tracking-[.2em]">Soon</span>
                </span>
            @endisset
        @endforeach
    </nav>

    <div class="border-t border-border px-6 py-7">
        <p class="tech-label text-white/35">Signed in as</p>
        <p class="mt-2 font-display text-2xl uppercase leading-none">{{ $admin->name }}</p>
        <p class="mt-1 truncate text-xs text-muted">{{ $admin->email }}</p>
        <div class="mt-6 flex items-baseline justify-between gap-4">
            <a href="{{ route('home') }}" class="text-link">View website</a>
            <form method="POST" action="{{ route('logout') }}" data-confirm="Sign out of the Admin Panel?">
                @csrf
                <button type="submit" class="text-link cursor-pointer">Sign out</button>
            </form>
        </div>
    </div>
</aside>
