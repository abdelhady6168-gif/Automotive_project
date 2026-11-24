{{-- Add a photograph to $vehicle (Admin\VehicleImageController::create). POSTs the file to ::store(). --}}
<x-layouts.admin :title="'New photograph — '.$vehicle->fullName()">
    <x-admin.page-header :eyebrow="'Manage / Vehicles / '.$vehicle->fullName().' / New photograph'" title="New photograph."
        text="It is added at the end of its type. Use the ↑ Up and ↓ Down buttons on the vehicle’s page to change the order; the first exterior photograph is the page’s hero." />

    <form method="POST" action="{{ route('admin.vehicles.images.store', $vehicle) }}" enctype="multipart/form-data" class="admin-panel p-6 md:p-10">
        @csrf
        @include('admin.vehicle-images.form')

        <div class="mt-10 flex items-center gap-6 border-t border-border pt-8">
            <button type="submit" class="admin-button">Upload photograph</button>
            <a href="{{ route('admin.vehicles.show', $vehicle) }}#photographs" class="admin-action">Cancel</a>
        </div>
    </form>
</x-layouts.admin>
