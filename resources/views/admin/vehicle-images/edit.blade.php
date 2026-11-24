{{--
    Edit one of $vehicle's photographs (Admin\VehicleImageController::edit):
    description and credits, and optionally a replacement file. Sent as PUT
    (@method) with the file (enctype multipart/form-data) to ::update().
--}}
<x-layouts.admin :title="'Edit photograph — '.$vehicle->fullName()">
    <x-admin.page-header :eyebrow="'Manage / Vehicles / '.$vehicle->fullName().' / Photograph'" title="Edit photograph." />

    <figure class="admin-panel mb-8 grid gap-6 p-6 md:grid-cols-[22rem_1fr] md:items-center">
        <img src="{{ $image->url() }}" alt="{{ $image->alt }}" class="aspect-[4/3] w-full object-cover">
        <figcaption class="text-sm leading-7 text-muted">
            <span class="tech-label text-red">Current file</span><br>
            <span class="font-mono text-xs text-white/70">{{ $image->path }}</span><br>
            @if ($isUploaded)
                Uploaded in the Admin Panel. Replacing it deletes this file after the new one has been saved.
            @else
                A project file (committed with the website). Replacing it uploads a new file; this original file is kept.
            @endif
        </figcaption>
    </figure>

    <form method="POST" action="{{ route('admin.vehicles.images.update', [$vehicle, $image]) }}" enctype="multipart/form-data" class="admin-panel p-6 md:p-10">
        @csrf
        @method('PUT')
        @include('admin.vehicle-images.form')

        <div class="mt-10 flex items-center gap-6 border-t border-border pt-8">
            <button type="submit" class="admin-button">Save photograph</button>
            <a href="{{ route('admin.vehicles.show', $vehicle) }}#photographs" class="admin-action">Cancel</a>
        </div>
    </form>
</x-layouts.admin>
