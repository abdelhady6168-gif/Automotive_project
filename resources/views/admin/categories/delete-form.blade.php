{{--
    Delete button for a category. HTML forms can only send GET or POST, so
    @method('DELETE') adds a hidden _method field; Laravel then treats the
    POST as DELETE and runs CategoryController::destroy().
    data-confirm asks first (resources/js/admin/confirm.js); the server still
    refuses to delete a category that has vehicles.
--}}
<form method="POST" action="{{ route('admin.categories.destroy', $category) }}"
      data-confirm="Delete the category “{{ $category->name }}”? This cannot be undone.">
    @csrf
    @method('DELETE')
    <button type="submit" class="admin-action admin-action-danger">Delete</button>
</form>
