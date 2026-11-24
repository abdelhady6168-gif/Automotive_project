{{--
    Delete button for a vehicle (sent as DELETE through @method). A vehicle
    with a dedicated 3D experience (the Jesko) shows no button; the server
    refuses to delete it anyway (VehicleController::destroy()).
--}}
@if ($vehicle->has_3d_experience)
    <span class="admin-action cursor-default text-white/30" title="Protected: it has a dedicated 3D experience">Protected</span>
@else
    <form method="POST" action="{{ route('admin.vehicles.destroy', $vehicle) }}"
          data-confirm="Delete “{{ $vehicle->fullName() }}” and its photograph records? This cannot be undone.">
        @csrf
        @method('DELETE')
        <button type="submit" class="admin-action admin-action-danger">Delete</button>
    </form>
@endif
