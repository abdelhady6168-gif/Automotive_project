{{--
    Edit a category (Admin\CategoryController::edit). The form is sent as PUT
    (@method) to ::update(), which saves only the validated fields.
--}}
<x-layouts.admin :title="'Edit '.$category->name">
    <x-admin.page-header eyebrow="Manage / Categories / Edit" :title="$category->name.'.'" />

    <form method="POST" action="{{ route('admin.categories.update', $category) }}" class="admin-panel p-6 md:p-10">
        @csrf
        @method('PUT')
        @include('admin.categories.form')

        <div class="mt-10 flex items-center gap-6 border-t border-border pt-8">
            <button type="submit" class="admin-button">Save changes</button>
            <a href="{{ route('admin.categories.show', $category) }}" class="admin-action">Cancel</a>
        </div>
    </form>
</x-layouts.admin>
