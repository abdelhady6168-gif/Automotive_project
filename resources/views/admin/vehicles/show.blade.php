{{--
    One vehicle (Admin\VehicleController::show): every field, grouped as on
    the edit form, the photographs in display order with their
    credits, and the 3D state ($status3D, Vehicle3DService::statusFor) with a link to
    the vehicle's 3D model page.
--}}
@php
    // What each photograph position is used for on the public vehicle page
    // (VehicleController@show distributes them in this order).
    $exteriorRole = fn (int $index) => match (true) {
        $index === 0 => 'Hero',
        $index <= 2 => 'Design',
        default => 'Exterior gallery',
    };
    $interiorRole = fn (int $index) => $index === 0 ? 'Interior section' : 'Interior gallery';

    $groups = [
        'Identity' => [
            'Slug' => $vehicle->slug,
            'Generation' => $vehicle->generation,
            'Order' => $vehicle->sort_order,
            'Tone' => ucfirst($vehicle->tone).' — '.App\Enums\VehicleTone::from($vehicle->tone)->label(),
        ],
        'Headline figures' => [
            'Power' => $vehicle->power.' ('.$vehicle->power_hp.' hp, used for sorting)',
            '0–60 MPH' => $vehicle->acceleration,
            'Top speed' => $vehicle->top_speed,
        ],
        'Technical specifications' => [
            'Powertrain' => $vehicle->powertrain,
            'Torque' => $vehicle->torque,
            'Transmission' => $vehicle->transmission,
            'Drivetrain' => $vehicle->drivetrain,
        ],
        'Editorial texts' => [
            'Descriptor' => $vehicle->descriptor,
            'Headline' => $vehicle->headline,
            'Exterior design' => $vehicle->design_text,
            'Engineering' => $vehicle->engineering_text,
            'Interior title' => $vehicle->interior_title,
            'Interior text' => $vehicle->interior_text,
        ],
    ];
    // Long values take the full width, so no row is left half empty.
    $wide = ['Exterior design', 'Engineering', 'Interior title', 'Interior text', 'Power'];
@endphp

<x-layouts.admin :title="$vehicle->fullName()">
    <x-admin.page-header :eyebrow="'Manage / Vehicles / '.$vehicle->manufacturer->name" :title="$vehicle->model.'.'">
        <a href="{{ route('vehicles.show', $vehicle) }}" class="text-link">View on website</a>
        <a href="{{ route('admin.vehicles.edit', $vehicle) }}" class="admin-button-secondary">Edit</a>
        @include('admin.vehicles.delete-form', ['vehicle' => $vehicle])
    </x-admin.page-header>

    {{-- Relationships --}}
    <dl class="admin-details mb-12">
        <div>
            <dt>Manufacturer</dt>
            <dd><a href="{{ route('admin.manufacturers.show', $vehicle->manufacturer) }}" class="underline decoration-red underline-offset-4">{{ $vehicle->manufacturer->name }}</a></dd>
        </div>
        <div>
            <dt>Category</dt>
            <dd><a href="{{ route('admin.categories.show', $vehicle->category) }}" class="underline decoration-red underline-offset-4">{{ $vehicle->category->name }}</a></dd>
        </div>
        <div class="sm:col-span-2">
            <dt>3D</dt>
            <dd>{{ $status3D['label'] }} · <a href="{{ route('admin.models.show', $vehicle) }}" class="underline decoration-red underline-offset-4">Manage 3D models</a></dd>
        </div>
    </dl>

    @foreach ($groups as $group => $fields)
        <section class="mb-12" aria-label="{{ $group }}">
            <h2 class="tech-label mb-4 flex items-center gap-3 text-muted">
                <span class="text-red">{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</span><span class="h-px w-8 bg-border"></span> {{ $group }}
            </h2>
            <dl class="admin-details">
                @foreach ($fields as $label => $value)
                    <div @class(['sm:col-span-2' => in_array($label, $wide, true)])>
                        <dt>{{ $label }}</dt>
                        <dd @class(['font-mono text-xs' => $label === 'Slug'])>{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @endforeach

    {{--
        Photographs, in the order the public page uses them. Exterior and
        interior each have their own order; the buttons below send the
        forms to Admin\VehicleImageController (add, edit, move, delete).
    --}}
    <div id="photographs"></div>
    @foreach (['Exterior' => [$vehicle->exteriorImages, $exteriorRole], 'Interior' => [$vehicle->interiorImages, $interiorRole]] as $type => [$images, $role])
        <section class="mb-12" aria-label="{{ $type }} photographs">
            <div class="mb-4 flex flex-wrap items-end justify-between gap-4">
                <h2 class="tech-label flex items-center gap-3 text-muted">
                    <span class="text-red">{{ $images->count() }}</span><span class="h-px w-8 bg-border"></span>
                    {{ $type }} {{ str('photograph')->plural($images->count()) }}
                </h2>
                <a href="{{ route('admin.vehicles.images.create', [$vehicle, 'type' => strtolower($type)]) }}" class="admin-button-secondary">
                    Add {{ strtolower($type) }} photograph
                </a>
            </div>
            @if ($images->isEmpty())
                <p class="admin-panel px-6 py-8 text-sm text-muted">
                    No {{ strtolower($type) }} photographs. The public page shows the “Photography acquisition pending” notice instead.
                </p>
            @else
                <ul class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                    @foreach ($images as $image)
                        <li class="flex flex-col border border-border bg-[#101010]">
                            <img src="{{ $image->url() }}" alt="{{ $image->alt }}" loading="lazy" class="aspect-[4/3] w-full object-cover">
                            <div class="flex-1 px-4 py-4">
                                <p class="tech-label text-red">{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }} · {{ $role($loop->index) }}</p>
                                <p class="mt-2 text-xs leading-5 text-white/80">{{ $image->alt }}</p>
                                <p class="mt-2 text-xs leading-5 text-muted">
                                    {{ $image->creator }} ·
                                    <a href="{{ $image->source_url }}" class="underline underline-offset-2" target="_blank" rel="noreferrer">{{ $image->source_name }}</a> ·
                                    {{ $image->license }}
                                </p>
                                <p class="tech-label mt-3 text-white/35">{{ $imageStorage->isUploaded($image->path) ? 'Uploaded' : 'Project file' }}</p>
                            </div>
                            {{-- Row 1: order within this type. Row 2: edit and delete. --}}
                            <div class="flex min-h-11 items-baseline gap-5 border-t border-border px-4 pt-3">
                                @if ($images->count() === 1)
                                    <span class="admin-action cursor-default text-white/30">Only photograph</span>
                                @endif
                                @foreach (['up' => '↑ Up', 'down' => '↓ Down'] as $direction => $label)
                                    @if (($direction === 'up' && ! $loop->parent->first) || ($direction === 'down' && ! $loop->parent->last))
                                        <form method="POST" action="{{ route('admin.vehicles.images.move', [$vehicle, $image]) }}">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="direction" value="{{ $direction }}">
                                            <button type="submit" class="admin-action" aria-label="Move {{ $direction }}">{{ $label }}</button>
                                        </form>
                                    @endif
                                @endforeach
                            </div>
                            <div class="flex items-baseline gap-5 px-4 pb-4 pt-1">
                                <a href="{{ route('admin.vehicles.images.edit', [$vehicle, $image]) }}" class="admin-action">Edit</a>
                                <form method="POST" action="{{ route('admin.vehicles.images.destroy', [$vehicle, $image]) }}"
                                      data-confirm="Remove this {{ strtolower($type) }} photograph from {{ $vehicle->fullName() }}?{{ $imageStorage->isUploaded($image->path) ? ' The uploaded file is deleted.' : ' The project file itself is kept.' }}">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="admin-action admin-action-danger">Delete</button>
                                </form>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endforeach
</x-layouts.admin>
