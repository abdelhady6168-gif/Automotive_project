{{--
    Vehicle list (Admin\VehicleController::index).
      $vehicles       one page of results (a paginator), with category, photo counts
      $filters        App\DTOs\VehicleFilters: the current search and filter values
      $statuses       [vehicle id => ['label' => …, 'available' => bool]], read-only 3D state
    The filter form uses GET, so every search has its own URL (shareable, back button works).
--}}
@php($filtered = $filters->getSearchTerm() !== null || $filters->getCategorySlug() !== null || $filters->getManufacturerSlug() !== null)

<x-layouts.admin title="Vehicles">
    <x-admin.page-header eyebrow="Manage / Vehicles" title="Vehicles."
        :text="$totalVehicles.' vehicles in the collection, in their curated order. Open a vehicle to see all of its details and photographs.'">
        <a href="{{ route('admin.vehicles.create') }}" class="admin-button">New vehicle</a>
    </x-admin.page-header>

    <form method="GET" action="{{ route('admin.vehicles.index') }}" class="admin-panel mb-8 grid items-end gap-6 p-6 md:grid-cols-[1.4fr_1fr_1fr_auto]" role="search">
        <x-admin.field name="q" label="Search">
            <input id="q" name="q" type="search" class="admin-field" value="{{ $filters->getSearchTerm() }}" placeholder="Manufacturer or model" maxlength="100">
        </x-admin.field>
        <x-admin.field name="category" label="Category">
            <select id="category" name="category" class="admin-field">
                <option value="">All categories</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->slug }}" @selected($filters->getCategorySlug() === $category->slug)>{{ $category->name }}</option>
                @endforeach
            </select>
        </x-admin.field>
        <x-admin.field name="maker" label="Manufacturer">
            <select id="maker" name="maker" class="admin-field">
                <option value="">All manufacturers</option>
                @foreach ($manufacturers as $manufacturer)
                    <option value="{{ $manufacturer->slug }}" @selected($filters->getManufacturerSlug() === $manufacturer->slug)>{{ $manufacturer->name }}</option>
                @endforeach
            </select>
        </x-admin.field>
        <div class="flex items-baseline gap-5 pb-1">
            <button type="submit" class="admin-button">Filter</button>
            @if ($filtered)
                <a href="{{ route('admin.vehicles.index') }}" class="admin-action">Reset</a>
            @endif
        </div>
    </form>

    @if ($vehicles->isEmpty())
        <div class="admin-panel px-8 py-14 text-center">
            <p class="font-serif text-3xl italic text-white/80">No vehicles match these filters.</p>
            <a href="{{ route('admin.vehicles.index') }}" class="text-link mt-6">Show all vehicles</a>
        </div>
    @else
        <p class="tech-label mb-4 text-muted">{{ "Showing {$vehicles->firstItem()}–{$vehicles->lastItem()} of {$vehicles->total()} ".($filtered ? 'matching ' : '').str('vehicle')->plural($vehicles->total()) }}</p>
        <div class="admin-panel overflow-x-auto">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th scope="col">Order</th>
                        <th scope="col">Vehicle</th>
                        <th scope="col">Category</th>
                        <th scope="col">Photographs</th>
                        <th scope="col">3D</th>
                        <th scope="col"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($vehicles as $vehicle)
                        @php($status = $statuses[$vehicle->id])
                        <tr>
                            <td class="tech-label text-red">{{ str_pad($vehicle->sort_order, 2, '0', STR_PAD_LEFT) }}</td>
                            <td>
                                <p class="tech-label text-muted">{{ $vehicle->manufacturer->name }}</p>
                                <a href="{{ route('admin.vehicles.show', $vehicle) }}" class="mt-1 block font-display text-2xl uppercase hover:text-red">{{ $vehicle->model }}</a>
                            </td>
                            <td class="text-muted">{{ $vehicle->category->name }}</td>
                            <td class="whitespace-nowrap">
                                {{ $vehicle->exterior_images_count }} <span class="text-muted">exterior</span>
                                <span class="mx-1 text-white/25">·</span>
                                {{ $vehicle->interior_images_count }} <span class="text-muted">interior</span>
                            </td>
                            <td class="tech-label {{ $status['available'] ? 'text-white' : 'text-white/35' }}">{{ $status['label'] }}</td>
                            <td>
                                <div class="flex items-baseline justify-end gap-5">
                                    <a href="{{ route('admin.vehicles.show', $vehicle) }}" class="admin-action">View</a>
                                    <a href="{{ route('admin.vehicles.edit', $vehicle) }}" class="admin-action">Edit</a>
                                    <a href="{{ route('vehicles.show', $vehicle) }}" class="admin-action">Website</a>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{ $vehicles->links('admin.pagination') }}
    @endif
</x-layouts.admin>
