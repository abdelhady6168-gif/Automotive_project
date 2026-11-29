{{--
    One vehicle's 3D models (Admin\VehicleModelController::show).
      $vehicle, $settings          the vehicle and its vehicle_3d_settings row (may be null)
      $overview                    status, next step and website state in plain words
                                   (App\Services\Models\ModelOverview::describe())
      $originals                   registered/uploaded originals, newest first
      $optimizedByParent           optimised copies, grouped by the original's id
      $history                     every optimisation run of this vehicle, newest first
      $registrableFiles            .glb files in public/models not registered yet
      $status3D, $framing, $fallback, $thresholdBytes, $uploadMaxMb, $library
      $sizeCheck                   result of "Check size" (only in that response), or null

    Page order follows the normal workflow:
      status banner → steps (Add · Validate · Preview & approve · Publish)
      → your models → add a model → Advanced settings (collapsed: optimisation,
      technical details, publishing and rollback, framing, history).
    Every step is a normal form; the page script adds the 3D preview, the
    profile presets, double-submit protection and the automatic refresh
    while an optimisation is queued or running.
--}}
@php
    $publishedId = $settings?->published_model_id;
    $previousId = $settings?->previous_model_id;
    $pending = $overview['pending'] !== null;
    $signature = $history->sortBy('id')->map(fn ($run) => $run->id.':'.$run->status)->implode(',');
    $runsByResult = $history->whereNotNull('result_model_id')->keyBy('result_model_id');

    // Errors that belong to the page rather than to one field.
    $pageErrors = collect(['model', 'previewed', 'profile', 'texture', 'geometry', 'compression'])
        ->flatMap(fn ($key) => $errors->get($key));
    // A form error inside a collapsed section opens that section.
    $advancedOpen = $sizeCheck !== null || $errors->hasAny(['profile', 'texture', 'geometry', 'compression', 'preset', 'reflection_brightness', ...App\Models\Vehicle3DSetting::FRAMING_FIELDS]);
    $addOpen = $originals->isEmpty() || $errors->hasAny(['path', 'model_file']);
@endphp

<x-layouts.admin :title="'3D · '.$vehicle->fullName()">
    <x-admin.page-header :eyebrow="'Manage / 3D models / '.$vehicle->manufacturer->name" :title="$vehicle->model.'.'">
        <a href="{{ route('admin.models.index') }}" class="text-link">All 3D models</a>
        <a href="{{ route('vehicles.show', $vehicle) }}" class="text-link">View on website</a>
    </x-admin.page-header>

    @if ($pageErrors->isNotEmpty())
        <div class="admin-flash admin-flash-error" role="alert">
            @foreach ($pageErrors as $message)
                <p>{{ $message }}</p>
            @endforeach
        </div>
    @endif

    <div data-model-page
         data-status-url="{{ route('admin.models.status', $vehicle) }}"
         data-signature="{{ $signature }}"
         @if ($pending && ! $sizeCheck) data-pending @endif>

        @include('admin.models.status-banner')

        {{-- 01 / Your models --}}
        @if ($originals->isNotEmpty())
            <section class="mb-14" aria-labelledby="models-title">
                <h2 id="models-title" class="tech-label mb-4 flex items-center gap-3 text-muted">
                    <span class="text-red">01</span><span class="h-px w-8 bg-border"></span> Your models
                </h2>
                <div class="grid gap-8">
                    @foreach ($originals as $original)
                        <article class="admin-panel" aria-label="{{ $original->original_filename }}">
                            @include('admin.models.model-card', ['model' => $original, 'run' => null])
                            @foreach ($optimizedByParent->get($original->id, collect()) as $optimized)
                                <div class="border-t border-border bg-black/25 pl-4 md:pl-10">
                                    @include('admin.models.model-card', ['model' => $optimized, 'run' => $runsByResult->get($optimized->id)])
                                </div>
                            @endforeach
                        </article>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- The 3D preview: hidden until "Preview" is used, then shown under that model. --}}
        @include('admin.models.viewer')

        {{-- 02 / Add a model (open while there is none) --}}
        @include('admin.models.add-model')

        {{-- 03 / Advanced settings --}}
        <details class="admin-advanced mb-14" id="advanced" @if ($advancedOpen) open @endif>
            <summary>
                <span class="tech-label flex items-center gap-3 text-muted">
                    <span class="text-red">03</span><span class="h-px w-8 bg-border"></span> Advanced settings
                </span>
                <span class="mt-2 block text-xs leading-5 text-white/45">
                    Optimisation with your own settings, technical details, publishing history and rollback, studio framing, public studio lighting and the optimisation history.
                </span>
            </summary>

            <div class="mt-8 grid gap-12">
                {{-- Optimisation of each valid original --}}
                <section aria-labelledby="optimise-title">
                    <h3 id="optimise-title" class="admin-subheading">Optimisation</h3>
                    @php($optimisable = $originals->filter->isValid())
                    @if ($optimisable->isEmpty())
                        <p class="admin-panel px-6 py-6 text-sm text-muted">Add a valid model first; it can then be optimised here.</p>
                    @else
                        <div class="grid gap-6">
                            @foreach ($optimisable as $original)
                                <div class="admin-panel">
                                    <p class="px-6 pt-5 text-sm">{{ $original->original_filename }} <span class="text-muted">· {{ App\Models\VehicleModel::formatBytes($original->size_bytes) }}</span></p>
                                    @include('admin.models.optimize-form', ['model' => $original])
                                </div>
                            @endforeach
                        </div>
                    @endif
                </section>

                @include('admin.models.live')
                @includeWhen($sizeCheck !== null, 'admin.models.size-check')
                @include('admin.models.framing-form')
                @include('admin.models.lighting-form')
                @include('admin.models.history')
            </div>
        </details>
    </div>
</x-layouts.admin>
