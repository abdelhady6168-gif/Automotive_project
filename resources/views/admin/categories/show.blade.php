{{-- One category (Admin\CategoryController::show): its details and the vehicles in it. --}}
<x-layouts.admin :title="$category->name">
    <x-admin.page-header eyebrow="Manage / Categories" :title="$category->name.'.'">
        <a href="{{ route('categories.show', $category) }}" class="text-link">View on website</a>
        <a href="{{ route('admin.categories.edit', $category) }}" class="admin-button-secondary">Edit</a>
        @include('admin.categories.delete-form', ['category' => $category])
    </x-admin.page-header>

    <div class="grid gap-10 xl:grid-cols-[1.2fr_.8fr]">
        <dl class="admin-details">
            <div><dt>Slug</dt><dd class="font-mono text-xs">{{ $category->slug }}</dd></div>
            <div><dt>Order</dt><dd>{{ $category->sort_order }}</dd></div>
            <div class="sm:col-span-2"><dt>Headline</dt><dd>{{ $category->headline }}</dd></div>
            <div class="sm:col-span-2"><dt>Introduction</dt><dd>{{ $category->intro }}</dd></div>
            <div><dt>Homepage chapter title</dt><dd>{{ $category->chapter_title }}</dd></div>
            <div><dt>Title typeface</dt><dd>{{ $category->usesSerifTitles() ? 'Serif' : 'Condensed display' }}</dd></div>
        </dl>

        <figure class="admin-panel">
            <img src="{{ asset($category->hero_image_path) }}" alt="{{ $category->hero_image_alt }}" class="aspect-[16/10] w-full object-cover">
            <figcaption class="px-5 py-4 text-xs leading-5 text-muted">
                <span class="font-mono">{{ $category->hero_image_path }}</span> — {{ $category->hero_image_alt }}
            </figcaption>
        </figure>
    </div>

    <section class="mt-14" aria-labelledby="vehicles-title">
        <h2 id="vehicles-title" class="tech-label flex items-center gap-3 text-muted">
            <span class="text-red">{{ $category->vehicles->count() }}</span><span class="h-px w-8 bg-border"></span>
            {{ str('vehicle')->plural($category->vehicles->count()) }} in this category
        </h2>
        @if ($category->vehicles->isEmpty())
            <p class="admin-panel mt-6 px-6 py-8 text-sm text-muted">No vehicles belong to this category, so it can be deleted.</p>
        @else
            <ul class="mt-6 grid gap-px border border-border bg-border md:grid-cols-2 xl:grid-cols-3">
                @foreach ($category->vehicles as $vehicle)
                    <li class="bg-[#101010] px-5 py-4">
                        <p class="tech-label text-muted">{{ $vehicle->manufacturer->name }}</p>
                        <a href="{{ route('vehicles.show', $vehicle) }}" class="mt-1 block font-display text-2xl uppercase hover:text-red">{{ $vehicle->model }}</a>
                    </li>
                @endforeach
            </ul>
            <p class="admin-hint">A category can only be deleted when no vehicles belong to it.</p>
        @endif
    </section>
</x-layouts.admin>
