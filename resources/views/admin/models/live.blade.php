{{--
    What the website shows right now, with Roll back and Unpublish.
    Part of admin/models/show.blade.php (uses its variables).
--}}
@php
    use App\Models\VehicleModel;

    $published = $settings?->publishedModel;
    $previous = $settings?->previousModel;
@endphp

<section aria-labelledby="live-title">
    <h3 id="live-title" class="admin-subheading">Publishing and rollback</h3>

    <dl class="admin-details">
        <div>
            <dt>Public state</dt>
            <dd>
                <span class="admin-badge" data-tone="{{ $status3D['available'] ? 'published' : 'no-model' }}">{{ $status3D['label'] }}</span>
            </dd>
        </div>
        <div>
            <dt>Published model</dt>
            <dd>
                @if ($published)
                    {{ $published->original_filename }}
                    <span class="text-muted">· {{ $published->isOriginal() ? 'original' : 'optimised' }} · {{ VehicleModel::formatBytes($published->size_bytes) }}</span>
                    @if ($settings->published_at)
                        <span class="block text-xs text-white/40">since {{ $settings->published_at->format('j M Y, H:i') }}</span>
                    @endif
                @elseif ($fallback)
                    None. The experience uses its fallback file
                    <code class="font-mono text-xs text-white/70">public/{{ $fallback }}</code>
                    <span class="block text-xs text-white/40">The fallback is never modified, moved or optimised by the Admin Panel.</span>
                @else
                    None. The studio shows “3D model reserved”.
                @endif
            </dd>
        </div>
        <div class="sm:col-span-2">
            <dt>Rollback</dt>
            <dd class="flex flex-wrap items-baseline justify-between gap-4">
                <span>
                    @if ($previous)
                        Previous: {{ $previous->original_filename }}
                        <span class="text-muted">· {{ $previous->isOriginal() ? 'original' : 'optimised' }} · {{ VehicleModel::formatBytes($previous->size_bytes) }}</span>
                    @else
                        <span class="text-muted">No previous model to return to.</span>
                    @endif
                </span>
                <span class="flex flex-wrap items-baseline gap-5">
                    @if ($previous)
                        <form method="POST" action="{{ route('admin.models.rollback', $vehicle) }}"
                              data-confirm="Make the previous model ({{ $previous->original_filename }}) live again?">
                            @csrf
                            <button type="submit" class="admin-action">Roll back</button>
                        </form>
                    @endif
                    @if ($published)
                        <form method="POST" action="{{ route('admin.models.unpublish', $vehicle) }}"
                              data-confirm="{{ $vehicle->has_3d_experience ? 'Take this model off the website? The experience returns to its fallback file.' : 'Take this model off the website? The studio shows “3D model reserved” again.' }}">
                            @csrf
                            <button type="submit" class="admin-action admin-action-danger">Unpublish</button>
                        </form>
                    @endif
                </span>
            </dd>
        </div>
    </dl>
</section>
