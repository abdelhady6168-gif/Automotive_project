{{-- Manufacturer list (Admin\ManufacturerController::index). vehicles_count and milestones_count come from withCount(). --}}
<x-layouts.admin title="Manufacturers">
    <x-admin.page-header eyebrow="Manage / Manufacturers" title="Manufacturers."
        text="In the order of the homepage’s numbered list. Open a manufacturer to manage its timeline milestones.">
        <a href="{{ route('admin.manufacturers.create') }}" class="admin-button">New manufacturer</a>
    </x-admin.page-header>

    @if ($manufacturers->isEmpty())
        <div class="admin-panel px-8 py-14 text-center">
            <p class="font-serif text-3xl italic text-white/80">No manufacturers yet.</p>
        </div>
    @else
        <div class="admin-panel overflow-x-auto">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th scope="col">Order</th>
                        <th scope="col">Manufacturer</th>
                        <th scope="col">Slug</th>
                        <th scope="col">Vehicles</th>
                        <th scope="col">Milestones</th>
                        <th scope="col">Page</th>
                        <th scope="col"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($manufacturers as $manufacturer)
                        <tr>
                            <td class="tech-label text-red">{{ str_pad($manufacturer->sort_order, 2, '0', STR_PAD_LEFT) }}</td>
                            <td>
                                <a href="{{ route('admin.manufacturers.show', $manufacturer) }}" class="font-display text-2xl uppercase hover:text-red">{{ $manufacturer->name }}</a>
                            </td>
                            <td class="font-mono text-xs text-muted">{{ $manufacturer->slug }}</td>
                            <td>{{ $manufacturer->vehicles_count }}</td>
                            <td>{{ $manufacturer->milestones_count }}</td>
                            <td class="tech-label {{ $manufacturer->has_page && $manufacturer->page ? 'text-white' : 'text-white/35' }}">
                                {{ $manufacturer->has_page && $manufacturer->page ? 'Published' : 'None' }}
                            </td>
                            <td>
                                <div class="flex items-baseline justify-end gap-5">
                                    <a href="{{ route('admin.manufacturers.show', $manufacturer) }}" class="admin-action">View</a>
                                    <a href="{{ route('admin.manufacturers.edit', $manufacturer) }}" class="admin-action">Edit</a>
                                    @include('admin.manufacturers.delete-form', ['manufacturer' => $manufacturer])
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-layouts.admin>
