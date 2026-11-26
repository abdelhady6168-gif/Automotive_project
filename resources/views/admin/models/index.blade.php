{{--
    3D model overview (Admin\VehicleModelController::index): every vehicle,
    its status in plain words and what to do next.
      $rows            per vehicle: 'vehicle' plus App\Services\Models\ModelOverview::describe()
                       (status, tone, next, website, websiteTone, …)
      $thresholdBytes  the automatic-optimisation threshold, in bytes
    Sizes, validation results and history are on each vehicle's page.
--}}
@php
    use App\Models\VehicleModel;

    $counts = $rows->countBy('status');
@endphp

<x-layouts.admin title="3D models">
    <x-admin.page-header eyebrow="Manage / 3D models" title="3D models."
        text="Each vehicle's 3D model, step by step: add a model, it is checked automatically, you preview it, then you publish it. Open a vehicle to continue where it stands." />

    {{-- How many vehicles are in each state --}}
    <ul class="mb-8 flex flex-wrap gap-3" aria-label="Summary">
        @foreach (['Published', 'Needs review', 'Processing', 'Failed', 'Not added'] as $label)
            {{-- A state no vehicle is in stays quiet (no red "Failed · 0"). --}}
            <li class="admin-badge" data-tone="{{ ($counts[$label] ?? 0) > 0 ? str($label)->slug() : 'not-added' }}">{{ $label }} · {{ $counts[$label] ?? 0 }}</li>
        @endforeach
    </ul>

    <div class="admin-panel overflow-x-auto">
        <table class="admin-table">
            <thead>
                <tr>
                    <th scope="col">Order</th>
                    <th scope="col">Vehicle</th>
                    <th scope="col">Status</th>
                    <th scope="col">Next step</th>
                    <th scope="col"><span class="sr-only">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    @php($vehicle = $row['vehicle'])
                    <tr>
                        <td class="tech-label text-red">{{ str_pad($vehicle->sort_order, 2, '0', STR_PAD_LEFT) }}</td>
                        <td>
                            <p class="tech-label text-muted">{{ $vehicle->manufacturer->name }}</p>
                            <a href="{{ route('admin.models.show', $vehicle) }}" class="mt-1 block font-display text-2xl uppercase hover:text-red">{{ $vehicle->model }}</a>
                        </td>
                        <td>
                            <span class="admin-badge" data-tone="{{ $row['tone'] }}">{{ $row['status'] }}</span>
                            @if ($row['websiteTone'] === 'fallback')
                                <p class="mt-2 text-xs text-white/50">Website uses its existing public file</p>
                            @elseif ($row['websiteTone'] === 'failed')
                                <p class="mt-2 text-xs text-[#e0605e]">Website model file missing</p>
                            @endif
                        </td>
                        <td class="text-sm text-white/80">{{ $row['next'] }}</td>
                        <td>
                            <div class="flex items-baseline justify-end gap-5">
                                <a href="{{ route('admin.models.show', $vehicle) }}" class="admin-action text-white">{{ $row['status'] === 'Not added' ? 'Add model' : 'Open' }}</a>
                                <a href="{{ route('vehicles.show', $vehicle) }}" class="admin-action">Website</a>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <p class="admin-hint mt-6">
        Models larger than {{ VehicleModel::formatBytes($thresholdBytes) }} are optimised automatically after they are added
        (except vehicles with a dedicated experience, such as the Jesko). Nothing is ever published without your approval.
    </p>
</x-layouts.admin>
