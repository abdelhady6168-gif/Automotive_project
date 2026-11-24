{{-- New category (Admin\CategoryController::create). The form POSTs to ::store(). --}}
<x-layouts.admin title="New category">
    <x-admin.page-header eyebrow="Manage / Categories / New" title="New category." />

    <form method="POST" action="{{ route('admin.categories.store') }}" class="admin-panel p-6 md:p-10">
        @csrf
        @include('admin.categories.form')

        <div class="mt-10 flex items-center gap-6 border-t border-border pt-8">
            <button type="submit" class="admin-button">Create category</button>
            <a href="{{ route('admin.categories.index') }}" class="admin-action">Cancel</a>
        </div>
    </form>
</x-layouts.admin>
