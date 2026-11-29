{{--
    One model file (an original or an optimised copy) in plain words: its
    state, the size-rule outcome, the one next action (highlighted), and the
    technical details folded away. Which actions appear follows the rules in
    App\Services\Models\ModelLibrary (the server checks them again).

    Variables: $model, $run (the run that created an optimised copy, or null),
    plus those of admin/models/show.blade.php.
--}}
@php
    use App\Models\VehicleModel;

    $isPublished = $model->id === $publishedId;
    $isPrevious = $model->id === $previousId;
    $copies = $model->isOriginal() ? $optimizedByParent->get($model->id, collect()) : collect();
    $copyInUse = $copies->contains(fn ($copy) => in_array($copy->id, [$publishedId, $previousId], true));
    $runs = $history->where('source_model_id', $model->id);
    $pendingRun = $runs->first(fn ($candidate) => $candidate->isPending());
    $automaticRun = $runs->where('trigger', 'automatic')->sortBy('id')->first();
    $valid = $model->isValid();
    $canDelete = ! $isPublished && ! $isPrevious && ! $copyInUse && ! $pendingRun;
    $parentSize = $model->parent?->size_bytes;
    $awaiting = $valid && in_array($model->status, [VehicleModel::STATUS_AWAITING_APPROVAL, VehicleModel::STATUS_REJECTED], true);
    $canPublish = $model->status === VehicleModel::STATUS_APPROVED && ! $isPublished;

    // The state, and the next step for THIS model, in plain words.
    [$label, $tone, $guidance] = match (true) {
        $isPublished => ['On the website', 'published', 'This model is live. To replace it, add or optimise another model and publish that.'],
        ! $valid => ['Failed validation', 'failed', 'This file cannot be used. Add a corrected file; this entry can be deleted.'],
        $model->status === VehicleModel::STATUS_REJECTED => ['Rejected', 'not-added', 'You rejected this model. You can still preview and approve it if you change your mind.'],
        $canPublish => ['Approved', 'needs-review', 'Next: publish it. The website switches to this model straight away.'],
        default => ['Needs review', 'needs-review', 'Next: preview it. “Approve” becomes available once it has loaded in the preview.'],
    };
@endphp

<div class="px-6 py-6" id="model-{{ $model->id }}" data-model-card>
    {{-- Name and state --}}
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <p class="tech-label text-red">{{ $model->isOriginal() ? 'Original · '.$model->sourceLabel() : 'Optimised copy' }}</p>
            <p class="mt-2 break-all font-display text-2xl uppercase leading-tight">{{ $model->original_filename }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <span class="admin-badge" data-tone="{{ $tone }}">{{ $label }}</span>
            @if ($isPrevious)
                <span class="admin-badge">Kept for rollback</span>
            @endif
        </div>
    </div>

    {{-- Size, and what the size rule decided (originals) or what was saved (copies) --}}
    <div class="mt-4 text-sm leading-6">
        @if ($model->isOriginal())
            <p>
                <span class="text-white">{{ VehicleModel::formatBytes($model->size_bytes) }}</span>
                <span class="text-muted" data-threshold-message>·
                    @if (! $valid)
                        not optimised, because it failed validation.
                    @elseif ($model->size_bytes <= $thresholdBytes)
                        Passed the size threshold ({{ VehicleModel::formatBytes($thresholdBytes) }}), so it was not optimised automatically.
                    @elseif ($vehicle->has_3d_experience)
                        Larger than the {{ VehicleModel::formatBytes($thresholdBytes) }} threshold, but this vehicle has a dedicated experience,
                        so it is never optimised automatically.
                    @elseif ($automaticRun)
                        Larger than the {{ VehicleModel::formatBytes($thresholdBytes) }} threshold, so an optimised copy was made automatically
                        ({{ strtolower($automaticRun->statusLabel()) }}).
                    @else
                        Larger than the {{ VehicleModel::formatBytes($thresholdBytes) }} threshold.
                    @endif
                </span>
            </p>
        @else
            <p>
                <span class="text-white">{{ VehicleModel::formatBytes($model->size_bytes) }}</span>
                @if ($parentSize)
                    <span class="text-muted">from {{ VehicleModel::formatBytes($parentSize) }} ·</span>
                    <span class="text-white">{{ number_format((1 - $model->size_bytes / $parentSize) * 100, 1) }} % smaller</span>
                @endif
                @if ($run)
                    <span class="text-muted">· {{ $run->profileLabel() }} ({{ $run->settingsSummary() }})</span>
                @endif
            </p>
        @endif
        @if ($model->validation_error)
            <p class="admin-error text-sm" role="alert">{{ $model->validation_error }}</p>
        @endif
        <p class="mt-2 text-white/70" data-guidance>{{ $guidance }}</p>
    </div>

    {{-- Actions: the next one is highlighted; the rest are small links. --}}
    <div class="mt-5 flex flex-wrap items-center gap-x-6 gap-y-3">
        @if ($valid)
            <button type="button" class="{{ $awaiting ? 'admin-button-secondary' : 'admin-action text-white' }}"
                    data-preview="{{ $model->url() }}" data-preview-id="{{ $model->id }}"
                    data-preview-label="{{ $model->original_filename }} · {{ $model->isOriginal() ? 'original' : 'optimised' }} · {{ VehicleModel::formatBytes($model->size_bytes) }}">
                Preview
            </button>
            @unless ($vehicle->has_3d_experience)
                {{-- Measures the file and shows framing suggestions; changes nothing. --}}
                <form method="POST" action="{{ route('admin.models.check-size', [$vehicle, $model]) }}#size-check" class="flex">
                    @csrf
                    <button type="submit" class="admin-action" data-busy-label="Checking…">Check size</button>
                </form>
            @endunless
        @endif

        @if ($awaiting)
            {{-- "previewed" is set by the page script after this file loaded in the preview. --}}
            <form method="POST" action="{{ route('admin.models.approve', [$vehicle, $model]) }}">
                @csrf
                <input type="hidden" name="previewed" value="0" data-previewed-for="{{ $model->id }}">
                <button type="submit" class="admin-button" data-approve-for="{{ $model->id }}" title="Preview the model first">Approve</button>
            </form>
        @endif

        @if ($canPublish)
            <form method="POST" action="{{ route('admin.models.publish', [$vehicle, $model]) }}"
                  data-confirm="Publish {{ $model->original_filename }}? The website shows it immediately{{ $publishedId ? '; the current model is kept for rollback' : '' }}.">
                @csrf
                <button type="submit" class="admin-button">Publish</button>
            </form>
        @endif

        <span class="flex-1"></span>

        @if (in_array($model->status, [VehicleModel::STATUS_AWAITING_APPROVAL, VehicleModel::STATUS_APPROVED], true) && ! $isPublished && ! $isPrevious)
            <form method="POST" action="{{ route('admin.models.reject', [$vehicle, $model]) }}">
                @csrf
                <button type="submit" class="admin-action">Reject</button>
            </form>
        @endif

        @if ($canDelete)
            <form method="POST" action="{{ route('admin.models.destroy', [$vehicle, $model]) }}"
                  data-confirm="{{ $model->source === VehicleModel::SOURCE_REGISTERED ? 'Remove this registration? The file stays in public/models.' : 'Delete this model and its file?' }}{{ $copies->isNotEmpty() ? ' Its '.$copies->count().' optimised '.str('copy')->plural($copies->count()).' and their files are deleted too.' : '' }}">
                @csrf
                @method('DELETE')
                <button type="submit" class="admin-action admin-action-danger">{{ $model->source === VehicleModel::SOURCE_REGISTERED ? 'Remove registration' : 'Delete' }}</button>
            </form>
        @else
            <span class="tech-label text-white/30">{{ $pendingRun ? 'Being optimised' : 'In use — cannot be deleted' }}</span>
        @endif
    </div>

    {{-- Technical details (validation results), folded away --}}
    @if ($model->validated_at)
        <details class="mt-5 border-t border-border pt-4 text-xs">
            <summary class="admin-action inline-block">Technical details</summary>
            <p class="mt-3 break-all font-mono text-[.7rem] text-white/40">public/{{ $model->path }} · {{ number_format($model->size_bytes) }} bytes</p>
            @if ($model->triangle_count || $model->validator_version)
                <dl class="admin-stats mt-4">
                    <div><dt>Triangles</dt><dd>{{ number_format((int) $model->triangle_count) }}</dd></div>
                    <div><dt>Vertices</dt><dd>{{ number_format((int) $model->vertex_count) }}</dd></div>
                    <div><dt>Meshes · nodes</dt><dd>{{ $model->mesh_count }} · {{ $model->node_count }}</dd></div>
                    <div><dt>Materials</dt><dd>{{ $model->material_count }}</dd></div>
                    <div><dt>Textures</dt><dd>{{ $model->texture_count }}@if ($model->max_texture_size) <span class="text-muted">· max {{ $model->max_texture_size }} px</span>@endif</dd></div>
                    <div><dt>Validator</dt><dd>{{ $model->validator_errors }} {{ str('error')->plural($model->validator_errors) }} · {{ $model->validator_warnings }} {{ str('warning')->plural($model->validator_warnings) }}</dd></div>
                    <div class="sm:col-span-2"><dt>Required extensions</dt><dd class="break-words font-mono text-[.7rem]">{{ $model->requiredExtensions() === [] ? 'none' : implode(', ', $model->requiredExtensions()) }}</dd></div>
                </dl>
                <p class="tech-label mt-3 text-white/30">
                    glTF {{ $model->gltf_version ?? '?' }} · Khronos glTF validator {{ $model->validator_version ?? '?' }} · checked {{ $model->validated_at->format('j M Y, H:i') }}
                    @if ($run && $run->triangles_before)
                        · triangles {{ number_format($run->triangles_before) }} → {{ number_format($run->triangles_after) }}
                    @endif
                </p>
            @endif
            @if (! empty($model->validation_messages))
                <p class="tech-label mt-4 text-muted">Validator messages ({{ count($model->validation_messages) }} shown)</p>
                <ul class="mt-3 grid gap-2 border-l-2 border-border pl-4 leading-5">
                    @foreach ($model->validation_messages as $message)
                        <li>
                            <span @class(['tech-label', 'text-[#e0605e]' => ($message['severity'] ?? '') === 'error', 'text-white/50' => ($message['severity'] ?? '') !== 'error'])>{{ $message['severity'] ?? '' }}</span>
                            <span class="font-mono text-white/50">{{ $message['code'] ?? '' }}</span>
                            <span class="text-white/80">{{ $message['message'] ?? '' }}</span>
                            @if (! empty($message['pointer']))
                                <span class="font-mono text-white/30">{{ $message['pointer'] }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </details>
    @endif
</div>
