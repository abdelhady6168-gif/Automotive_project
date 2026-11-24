{{-- Edit a manufacturer (Admin\ManufacturerController::edit). Sent as PUT to ::update(). --}}
<x-layouts.admin :title="'Edit '.$manufacturer->name">
    <x-admin.page-header eyebrow="Manage / Manufacturers / Edit" :title="$manufacturer->name.'.'" />

    <form method="POST" action="{{ route('admin.manufacturers.update', $manufacturer) }}" class="admin-panel p-6 md:p-10">
        @csrf
        @method('PUT')
        @include('admin.manufacturers.form')

        <div class="mt-10 flex items-center gap-6 border-t border-border pt-8">
            <button type="submit" class="admin-button">Save changes</button>
            <a href="{{ route('admin.manufacturers.show', $manufacturer) }}" class="admin-action">Cancel</a>
        </div>
    </form>
</x-layouts.admin>
