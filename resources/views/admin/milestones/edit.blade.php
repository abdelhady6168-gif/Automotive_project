{{-- Edit one of $manufacturer's milestones (Admin\ManufacturerMilestoneController::edit). Sent as PUT to ::update(). --}}
<x-layouts.admin :title="'Edit milestone — '.$manufacturer->name">
    <x-admin.page-header :eyebrow="'Manage / Manufacturers / '.$manufacturer->name.' / Milestone'" :title="$milestone->year.'.'" />

    <form method="POST" action="{{ route('admin.manufacturers.milestones.update', [$manufacturer, $milestone]) }}" class="admin-panel p-6 md:p-10">
        @csrf
        @method('PUT')
        @include('admin.milestones.form')

        <div class="mt-10 flex items-center gap-6 border-t border-border pt-8">
            <button type="submit" class="admin-button">Save milestone</button>
            <a href="{{ route('admin.manufacturers.show', $manufacturer) }}" class="admin-action">Cancel</a>
        </div>
    </form>
</x-layouts.admin>
