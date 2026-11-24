{{-- Delete button for a manufacturer (sent as DELETE through @method; see categories/delete-form). --}}
<form method="POST" action="{{ route('admin.manufacturers.destroy', $manufacturer) }}"
      data-confirm="Delete “{{ $manufacturer->name }}”, its milestones and its page content? This cannot be undone.">
    @csrf
    @method('DELETE')
    <button type="submit" class="admin-action admin-action-danger">Delete</button>
</form>
