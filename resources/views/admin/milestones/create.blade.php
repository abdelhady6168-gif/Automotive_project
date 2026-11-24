{{-- New milestone for $manufacturer (Admin\ManufacturerMilestoneController::create). POSTs to ::store(). --}}
<x-layouts.admin :title="'New milestone — '.$manufacturer->name">
    <x-admin.page-header :eyebrow="'Manage / Manufacturers / '.$manufacturer->name.' / New milestone'" title="New milestone." />

    <form method="POST" action="{{ route('admin.manufacturers.milestones.store', $manufacturer) }}" class="admin-panel p-6 md:p-10">
        @csrf
        @include('admin.milestones.form')

        <div class="mt-10 flex items-center gap-6 border-t border-border pt-8">
            <button type="submit" class="admin-button">Add milestone</button>
            <a href="{{ route('admin.manufacturers.show', $manufacturer) }}" class="admin-action">Cancel</a>
        </div>
    </form>
</x-layouts.admin>
