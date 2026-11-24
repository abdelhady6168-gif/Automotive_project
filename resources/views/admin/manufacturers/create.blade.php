{{-- New manufacturer (Admin\ManufacturerController::create). POSTs to ::store(). --}}
<x-layouts.admin title="New manufacturer">
    <x-admin.page-header eyebrow="Manage / Manufacturers / New" title="New manufacturer." />

    <form method="POST" action="{{ route('admin.manufacturers.store') }}" class="admin-panel p-6 md:p-10">
        @csrf
        @include('admin.manufacturers.form')

        <div class="mt-10 flex items-center gap-6 border-t border-border pt-8">
            <button type="submit" class="admin-button">Create manufacturer</button>
            <a href="{{ route('admin.manufacturers.index') }}" class="admin-action">Cancel</a>
        </div>
    </form>
</x-layouts.admin>
