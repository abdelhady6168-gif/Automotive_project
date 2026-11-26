{{--
    The top of a vehicle's 3D page: what the website shows, the status, the
    next step, and the four workflow steps. While an optimisation is queued
    or running it says so, offers Cancel (queued only) and warns when no
    queue worker seems to be running.
    Part of admin/models/show.blade.php ($overview from ModelOverview::describe()).
--}}
@php
    use App\Models\ModelOptimization;

    $steps = [
        1 => ['Add model', 'Register a file from public/models or upload a .glb.'],
        2 => ['Validate', 'Checked automatically when it is added; large models are optimised too.'],
        3 => ['Preview & approve', 'Look at it in the 3D preview, then approve it.'],
        4 => ['Publish', 'Put it on the website. The previous model is kept for rollback.'],
    ];
    $run = $overview['pending'];
    $target = $overview['nextModel'] ? '#model-'.$overview['nextModel']->id : ($overview['step'] === 1 ? '#add-model' : null);
@endphp

<section class="admin-panel mb-14" aria-labelledby="status-title">
    <div class="grid gap-6 px-6 py-6 lg:grid-cols-[1fr_auto] lg:items-center">
        <div>
            <h2 id="status-title" class="sr-only">Status</h2>
            <p class="flex flex-wrap items-center gap-3">
                <span class="admin-badge" data-tone="{{ $overview['tone'] }}" data-model-status>{{ $overview['status'] }}</span>
                <span class="text-lg text-white">{{ $overview['next'] }}</span>
            </p>
            <p class="mt-3 text-sm text-muted">
                <span class="tech-label text-white/40">Website</span>
                <span class="ml-2 @if ($overview['websiteTone'] === 'failed') text-[#e0605e] @endif" data-website-state>{{ $overview['website'] }}</span>
                @if ($overview['websiteTone'] === 'fallback' && $fallback)
                    <code class="ml-1 font-mono text-xs text-white/50">public/{{ $fallback }}</code>
                @endif
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-5">
            @if ($settings?->published_model_id || $settings?->previous_model_id)
                <a href="#live-title" class="admin-action" data-open-advanced>Roll back or unpublish</a>
            @endif
            @if ($target)
                <a href="{{ $target }}" class="admin-button">{{ $overview['step'] === 1 ? 'Add a model' : 'Go to the model' }}</a>
            @endif
        </div>
    </div>

    {{-- While something is being processed --}}
    @if ($run)
        <div class="border-t border-border px-6 py-5" role="status" data-pending-notice>
            <p class="flex flex-wrap items-center gap-3 text-sm">
                <span class="admin-badge" data-tone="processing">{{ $run->status === ModelOptimization::STATUS_RUNNING ? 'Optimising' : 'Waiting to start' }}</span>
                <span class="text-white/80">
                    {{ $run->profileLabel() }} optimisation of {{ $run->sourceModel?->original_filename }}
                    @if ($run->status === ModelOptimization::STATUS_RUNNING)
                        — started {{ $run->started_at?->diffForHumans() }}. This page refreshes by itself when it is done.
                    @else
                        — queued {{ $run->created_at->diffForHumans() }}.
                    @endif
                </span>
            </p>
            @if ($overview['idleWorker'])
                <p class="admin-error mt-3 text-sm" role="alert" data-idle-worker>
                    It has not started yet: no queue worker seems to be running. Start one with
                    <code class="font-mono text-xs">composer run dev</code> (or <code class="font-mono text-xs">php artisan queue:work --timeout=1800</code>),
                    or cancel the optimisation.
                </p>
            @endif
            @if ($run->status === ModelOptimization::STATUS_QUEUED)
                <form method="POST" action="{{ route('admin.models.cancel', [$vehicle, $run]) }}" class="mt-4"
                      data-confirm="Cancel this optimisation? Nothing else changes: the model and the website stay exactly as they are.">
                    @csrf
                    <button type="submit" class="admin-button-secondary">Cancel optimisation</button>
                </form>
            @else
                <p class="admin-hint">A running optimisation cannot be cancelled; it finishes or fails on its own and never changes the original or the website.</p>
            @endif
        </div>
    @endif

    {{-- The four steps --}}
    <ol class="admin-steps border-t border-border" aria-label="Workflow">
        @foreach ($steps as $number => [$label, $text])
            @php($state = $overview['step'] > $number ? 'done' : ($overview['step'] === $number ? 'current' : 'todo'))
            <li data-state="{{ $state }}" @if ($state === 'current') aria-current="step" @endif>
                <span class="tech-label">{{ $state === 'done' ? '✓' : str_pad($number, 2, '0', STR_PAD_LEFT) }} · {{ $label }}</span>
                <span class="mt-1 block text-xs leading-5">{{ $text }}</span>
            </li>
        @endforeach
    </ol>
</section>
