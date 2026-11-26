{{--
    Manual optimisation of an original: a profile, whose values fill the
    advanced controls (resources/js/admin/model-page.js). Changing a value
    makes the run "Custom". The original is only read; the result is a new,
    separate file that needs its own preview and approval.
    Part of admin/models/show.blade.php; $model is a valid original.
--}}
@php
    $profiles = config('vehicle_3d.profiles');
    // For a dedicated experience (the Jesko) the safe choice is compression
    // only: High Quality keeps all geometry and does not resize its textures.
    $default = $vehicle->has_3d_experience ? 'high_quality' : config('vehicle_3d.models.default_profile');
    $start = $profiles[$default] ?? reset($profiles);
    $runs = $history->where('source_model_id', $model->id);
    $busy = $runs->contains(fn ($run) => $run->isPending());
    $lastRun = $runs->first();
    $field = 'optimize-'.$model->id;
@endphp

<form method="POST" action="{{ route('admin.models.optimize', [$vehicle, $model]) }}"
      class="border-t border-border bg-black/20 px-6 py-6" data-optimize-form data-profiles='@json($profiles)'>
    @csrf
    <div class="flex flex-wrap items-baseline justify-between gap-4">
        <p class="font-display text-xl uppercase">Optimise this original</p>
        <p class="text-xs text-muted">Creates a separate optimised copy. The original file is never changed.</p>
    </div>

    @if ($lastRun?->status === App\Models\ModelOptimization::STATUS_FAILED)
        <p class="admin-error mt-4 text-sm" role="alert">
            The last optimisation failed: {{ $lastRun->error }} The original and the website are unaffected; adjust the settings or start it again.
        </p>
    @endif
    @if ($vehicle->has_3d_experience)
        <p class="admin-hint">
            This vehicle’s experience depends on the model’s exact shape and material names. Keep geometry at 100 % and textures at 4K
            (no texture is resized) so only the compression changes, then compare the preview with the original before approving.
        </p>
    @endif

    <div class="mt-5 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
        <div>
            <label for="{{ $field }}-profile" class="tech-label text-muted">Profile</label>
            <select id="{{ $field }}-profile" name="profile" class="admin-field" data-profile>
                @foreach ($profiles as $key => $profile)
                    <option value="{{ $key }}" @selected($key === $default)>{{ $profile['label'] }}</option>
                @endforeach
                <option value="custom">Custom</option>
            </select>
        </div>
        <div>
            <label for="{{ $field }}-texture" class="tech-label text-muted">Texture resolution</label>
            <select id="{{ $field }}-texture" name="texture" class="admin-field" data-setting="texture">
                @foreach ([1024 => '1K (1024 px)', 2048 => '2K (2048 px)', 4096 => '4K (4096 px)'] as $value => $label)
                    <option value="{{ $value }}" @selected($start['texture'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="{{ $field }}-geometry" class="tech-label text-muted">Geometry kept (%)</label>
            <input id="{{ $field }}-geometry" name="geometry" type="number" min="10" max="100" step="1" class="admin-field"
                   value="{{ $start['geometry'] }}" data-setting="geometry">
        </div>
        <div>
            <label for="{{ $field }}-compression" class="tech-label text-muted">Compression</label>
            <select id="{{ $field }}-compression" name="compression" class="admin-field" data-setting="compression">
                @foreach (['none' => 'None', 'meshopt' => 'Meshopt', 'draco' => 'Draco'] as $value => $label)
                    <option value="{{ $value }}" @selected($start['compression'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    </div>
    <p class="admin-hint">Only textures larger than the chosen resolution are reduced. 100 % geometry means no simplification.</p>

    <div class="mt-5">
        <button type="submit" class="admin-button-secondary" @disabled($busy)>{{ $busy ? 'Optimisation in progress' : 'Queue optimisation' }}</button>
    </div>
</form>
