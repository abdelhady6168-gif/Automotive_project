{{--
    Every optimisation run of this vehicle's models (model_optimizations),
    newest first. Part of admin/models/show.blade.php.
--}}
@php use App\Models\VehicleModel; @endphp

<section aria-labelledby="history-title">
    <h3 id="history-title" class="admin-subheading">Optimisation history</h3>

    @if ($history->isEmpty())
        <p class="admin-panel px-6 py-8 text-sm text-muted">No optimisations yet.</p>
    @else
        <div class="admin-panel overflow-x-auto">
            <table class="admin-table">
                <thead>
                    <tr>
                        <th scope="col">Started</th>
                        <th scope="col">Source</th>
                        <th scope="col">Settings</th>
                        <th scope="col">Status</th>
                        <th scope="col">Size</th>
                        <th scope="col">Triangles</th>
                        <th scope="col">Duration</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($history as $run)
                        <tr>
                            <td class="whitespace-nowrap">
                                <time class="text-xs" datetime="{{ $run->created_at->toIso8601String() }}">{{ $run->created_at->format('j M Y, H:i') }}</time>
                                <p class="tech-label mt-1 text-muted">{{ $run->trigger === 'automatic' ? 'Automatic' : 'Manual · '.($run->user?->name ?? 'a deleted account') }}</p>
                            </td>
                            <td class="max-w-56 truncate text-xs text-white/80" title="{{ $run->sourceModel?->original_filename }}">{{ $run->sourceModel?->original_filename ?? '—' }}</td>
                            <td class="text-xs">
                                <span class="text-white">{{ $run->profileLabel() }}</span>
                                <span class="block text-muted">{{ $run->settingsSummary() }}</span>
                            </td>
                            <td>
                                <span class="admin-badge" data-tone="{{ $run->isPending() ? 'processing' : ['failed' => 'failed', 'cancelled' => 'not-added'][$run->status] ?? 'approved' }}">{{ $run->statusLabel() }}</span>
                                @if ($run->error)
                                    <p class="mt-2 max-w-72 text-xs leading-5 text-[#e0605e]">{{ $run->error }}</p>
                                @endif
                            </td>
                            <td class="whitespace-nowrap text-xs">
                                {{ VehicleModel::formatBytes($run->size_before) }}
                                @if ($run->size_after !== null)
                                    → {{ VehicleModel::formatBytes($run->size_after) }}
                                    <span class="block text-muted">{{ $run->reductionPercent() }} % smaller</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap text-xs">
                                {{ $run->triangles_before !== null ? number_format($run->triangles_before) : '—' }}
                                @if ($run->triangles_after !== null)
                                    → {{ number_format($run->triangles_after) }}
                                @endif
                            </td>
                            <td class="whitespace-nowrap text-xs text-muted">{{ $run->duration_ms !== null ? number_format($run->duration_ms / 1000, 1).' s' : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
