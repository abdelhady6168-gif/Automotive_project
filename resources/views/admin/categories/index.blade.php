{{-- Category list (Admin\CategoryController::index). $categories have vehicles_count (withCount). --}}
<x-layouts.admin title="Categories">
    <x-admin.page-header eyebrow="Manage / Categories" title="Categories."
        text="The collections of the exhibition, in the order they appear on the website.">
        <a href="{{ route('admin.categories.create') }}" class="admin-button">New category</a>
    </x-admin.page-header>

    @if ($categories->isEmpty())
        <div class="admin-panel px-8 py-14 text-center">
            <p class="font-serif text-3xl italic text-white/80">No categories yet.</p>
            <p class="mt-4 text-xs text-muted">Create the first collection to start organising vehicles.</p>
        </div>
    @else
        <div class="admin-panel overflow-x-auto">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th scope="col">Order</th>
                        <th scope="col">Category</th>
                        <th scope="col">Slug</th>
                        <th scope="col">Vehicles</th>
                        <th scope="col"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($categories as $category)
                        <tr>
                            <td class="tech-label text-red">{{ str_pad($category->sort_order, 2, '0', STR_PAD_LEFT) }}</td>
                            <td>
                                <a href="{{ route('admin.categories.show', $category) }}" class="font-display text-2xl uppercase hover:text-red">{{ $category->name }}</a>
                            </td>
                            <td class="font-mono text-xs text-muted">{{ $category->slug }}</td>
                            <td>{{ $category->vehicles_count }}</td>
                            <td>
                                <div class="flex items-baseline justify-end gap-5">
                                    <a href="{{ route('admin.categories.show', $category) }}" class="admin-action">View</a>
                                    <a href="{{ route('admin.categories.edit', $category) }}" class="admin-action">Edit</a>
                                    @include('admin.categories.delete-form', ['category' => $category])
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-layouts.admin>
