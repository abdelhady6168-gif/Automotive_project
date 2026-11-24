{{--
    Heading of an Admin Panel page, in the dashboard's style.

    <x-admin.page-header eyebrow="Manage / Categories" title="Categories.">
        <a class="admin-button" href="…">New category</a>   ← optional actions, on the right
    </x-admin.page-header>
--}}
@props(['eyebrow', 'title', 'text' => null])

<header class="mb-12 flex flex-wrap items-end justify-between gap-8">
    <div class="min-w-0">
        <p class="tech-label text-red">{{ $eyebrow }}</p>
        <h1 class="mt-5 font-display text-6xl font-semibold uppercase leading-[.85] md:text-7xl">{{ $title }}</h1>
        @if ($text)
            <p class="mt-5 max-w-2xl text-sm leading-7 text-muted">{{ $text }}</p>
        @endif
    </div>
    @if ($slot->isNotEmpty())
        <div class="flex flex-wrap items-center gap-4">{{ $slot }}</div>
    @endif
</header>
