{{-- Edit a vehicle (Admin\VehicleController::edit). Sent as PUT (@method) to ::update(). --}}
<x-layouts.admin :title="'Edit '.$vehicle->fullName()">
    <x-admin.page-header :eyebrow="'Manage / Vehicles / '.$vehicle->manufacturer->name.' / Edit'" :title="$vehicle->model.'.'" />

    <form method="POST" action="{{ route('admin.vehicles.update', $vehicle) }}" class="admin-panel p-6 md:p-10">
        @csrf
        @method('PUT')
        @include('admin.vehicles.form')

        <div class="mt-10 flex items-center gap-6 border-t border-border pt-8">
            <button type="submit" class="admin-button">Save changes</button>
            <a href="{{ route('admin.vehicles.show', $vehicle) }}" class="admin-action">Cancel</a>
        </div>
    </form>
</x-layouts.admin>
