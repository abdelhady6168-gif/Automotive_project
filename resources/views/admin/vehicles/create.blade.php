{{-- New vehicle (Admin\VehicleController::create). The form POSTs to ::store(). --}}
<x-layouts.admin title="New vehicle">
    <x-admin.page-header eyebrow="Manage / Vehicles / New" title="New vehicle."
        text="Photographs are added after the vehicle has been created. Without a 3D model, its page shows “3D model reserved”." />

    <form method="POST" action="{{ route('admin.vehicles.store') }}" class="admin-panel p-6 md:p-10">
        @csrf
        @include('admin.vehicles.form')

        <div class="mt-10 flex items-center gap-6 border-t border-border pt-8">
            <button type="submit" class="admin-button">Create vehicle</button>
            <a href="{{ route('admin.vehicles.index') }}" class="admin-action">Cancel</a>
        </div>
    </form>
</x-layouts.admin>
