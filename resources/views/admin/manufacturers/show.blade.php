{{--
    One manufacturer (Admin\ManufacturerController::show): details, its timeline
    milestones (managed here) and its vehicles.
--}}
@php($published = $manufacturer->has_page && $manufacturer->page)

<x-layouts.admin :title="$manufacturer->name">
    <x-admin.page-header eyebrow="Manage / Manufacturers" :title="$manufacturer->name.'.'">
        @if ($published)
            <a href="{{ route('manufacturers.show', $manufacturer) }}" class="text-link">View page on website</a>
        @endif
        <a href="{{ route('admin.manufacturers.edit', $manufacturer) }}" class="admin-button-secondary">Edit</a>
        @include('admin.manufacturers.delete-form', ['manufacturer' => $manufacturer])
    </x-admin.page-header>

    <dl class="admin-details">
        <div><dt>Slug</dt><dd class="font-mono text-xs">{{ $manufacturer->slug }}</dd></div>
        <div><dt>Order</dt><dd>{{ $manufacturer->sort_order }}</dd></div>
        <div><dt>Founded</dt><dd>{{ $manufacturer->founded_year ?? '—' }}</dd></div>
        <div><dt>Founder</dt><dd>{{ $manufacturer->founder ?? '—' }}</dd></div>
        <div><dt>Home city</dt><dd>{{ $manufacturer->home_city ?? '—' }}</dd></div>
        <div>
            <dt>Manufacturer page</dt>
            <dd>{{ $published ? 'Published' : ($manufacturer->page ? 'Content exists, not published' : 'No page content yet') }}</dd>
        </div>
    </dl>

    {{-- Timeline milestones --}}
    <section class="mt-14" aria-labelledby="milestones-title">
        <div class="flex flex-wrap items-end justify-between gap-6">
            <h2 id="milestones-title" class="tech-label flex items-center gap-3 text-muted">
                <span class="text-red">{{ $manufacturer->milestones->count() }}</span><span class="h-px w-8 bg-border"></span>
                Timeline {{ str('milestone')->plural($manufacturer->milestones->count()) }}
            </h2>
            <a href="{{ route('admin.manufacturers.milestones.create', $manufacturer) }}" class="admin-button">Add milestone</a>
        </div>

        @if ($manufacturer->milestones->isEmpty())
            <p class="admin-panel mt-6 px-6 py-8 text-sm text-muted">No milestones yet. They appear on the manufacturer page’s timeline, oldest first.</p>
        @else
            <div class="admin-panel mt-6 overflow-x-auto">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th scope="col">Year</th>
                            <th scope="col">Milestone</th>
                            <th scope="col"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($manufacturer->milestones as $milestone)
                            <tr>
                                <td class="font-display text-3xl font-semibold">{{ $milestone->year }}</td>
                                <td>
                                    <p class="font-serif text-2xl">{{ $milestone->title }}</p>
                                    <p class="mt-1 max-w-2xl text-xs leading-5 text-muted">{{ $milestone->description }}</p>
                                </td>
                                <td>
                                    <div class="flex items-baseline justify-end gap-5">
                                        <a href="{{ route('admin.manufacturers.milestones.edit', [$manufacturer, $milestone]) }}" class="admin-action">Edit</a>
                                        <form method="POST" action="{{ route('admin.manufacturers.milestones.destroy', [$manufacturer, $milestone]) }}"
                                              data-confirm="Delete the milestone “{{ $milestone->year }} · {{ $milestone->title }}”?">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="admin-action admin-action-danger">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="admin-hint">Milestones are kept in year order automatically.</p>
        @endif
    </section>

    {{-- Vehicles --}}
    <section class="mt-14" aria-labelledby="vehicles-title">
        <h2 id="vehicles-title" class="tech-label flex items-center gap-3 text-muted">
            <span class="text-red">{{ $manufacturer->vehicles->count() }}</span><span class="h-px w-8 bg-border"></span>
            {{ str('vehicle')->plural($manufacturer->vehicles->count()) }}
        </h2>
        @if ($manufacturer->vehicles->isEmpty())
            <p class="admin-panel mt-6 px-6 py-8 text-sm text-muted">No vehicles belong to this manufacturer, so it can be deleted.</p>
        @else
            <ul class="mt-6 grid gap-px border border-border bg-border md:grid-cols-2 xl:grid-cols-3">
                @foreach ($manufacturer->vehicles as $vehicle)
                    <li class="bg-[#101010] px-5 py-4">
                        <p class="tech-label text-muted">{{ $vehicle->category->name }}</p>
                        <a href="{{ route('vehicles.show', $vehicle) }}" class="mt-1 block font-display text-2xl uppercase hover:text-red">{{ $vehicle->model }}</a>
                    </li>
                @endforeach
            </ul>
            <p class="admin-hint">A manufacturer can only be deleted when no vehicles belong to it.</p>
        @endif
    </section>
</x-layouts.admin>
