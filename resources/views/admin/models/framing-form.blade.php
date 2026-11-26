{{--
    The shared studio's framing (vehicle_3d_settings): a preset, plus optional
    overrides. An empty field uses the preset's value (shown as placeholder).
    Not used by a dedicated experience: the Jesko's camera path is authored
    in resources/js/three/jesko-experience.js.
    Part of admin/models/show.blade.php.
--}}
@php
    $presets = config('vehicle_3d.presets');
    $currentPreset = old('preset', $settings?->preset ?? config('vehicle_3d.default_preset'));
    $preset = $presets[$currentPreset] ?? reset($presets);
    // field => [label, value of the preset (placeholder), step]
    $fields = [
        'scale' => ['Scale', $preset['scale'], '0.001'], // 3 decimals, as stored (decimal 8,3), e.g. 0.064
        'position_x' => ['Position X (m)', $preset['position'][0], '0.01'],
        'position_y' => ['Position Y (m)', $preset['position'][1], '0.01'],
        'position_z' => ['Position Z (m)', $preset['position'][2], '0.01'],
        'rotation_x' => ['Rotation X (°)', $preset['rotation'][0], '0.1'],
        'rotation_y' => ['Rotation Y (°)', $preset['rotation'][1], '0.1'],
        'rotation_z' => ['Rotation Z (°)', $preset['rotation'][2], '0.1'],
        'camera_distance' => ['Camera distance', $preset['camera_distance'], '0.01'],
        'camera_height' => ['Camera height', $preset['camera_height'], '0.01'],
        'target_height' => ['Target height', $preset['target_height'], '0.01'],
        'field_of_view' => ['Field of view (°)', $preset['field_of_view'], '0.1'],
    ];
    // The preset values per field, for the page script (placeholders follow the preset).
    $presetValues = collect($presets)->map(fn ($values) => [
        'scale' => $values['scale'],
        'position_x' => $values['position'][0], 'position_y' => $values['position'][1], 'position_z' => $values['position'][2],
        'rotation_x' => $values['rotation'][0], 'rotation_y' => $values['rotation'][1], 'rotation_z' => $values['rotation'][2],
        'camera_distance' => $values['camera_distance'], 'camera_height' => $values['camera_height'],
        'target_height' => $values['target_height'], 'field_of_view' => $values['field_of_view'],
    ]);
@endphp

<section aria-labelledby="framing-title">
    <h3 id="framing-title" class="admin-subheading">Studio framing</h3>

    @if ($vehicle->has_3d_experience)
        <p class="admin-panel px-6 py-6 text-sm leading-6 text-muted">
            This vehicle has a dedicated 3D experience. Its camera path, lighting and materials are authored in
            <code class="font-mono text-xs text-white/70">resources/js/three/jesko-experience.js</code> and are not changed here.
        </p>
    @else
        <form method="POST" action="{{ route('admin.models.framing', $vehicle) }}" class="admin-panel p-6" data-framing-form data-presets='@json($presetValues)'>
            @csrf
            @method('PUT')
            <div class="grid gap-6 lg:grid-cols-[1fr_2fr]">
                <x-admin.field name="preset" label="Preset (body type)" hint="An empty field below uses the preset's value, shown in grey.">
                    <select id="preset" name="preset" class="admin-field" data-preset @error('preset') aria-invalid="true" @enderror>
                        @foreach ($presets as $key => $values)
                            <option value="{{ $key }}" @selected($currentPreset === $key)>{{ str($key)->replace('_', ' ')->title() }}</option>
                        @endforeach
                    </select>
                </x-admin.field>
                <p class="self-end text-xs leading-6 text-muted">
                    In use now: scale {{ $framing['scale'] }} · position {{ implode(' / ', $framing['position']) }} ·
                    rotation {{ implode(' / ', $framing['rotation']) }}° · camera {{ $framing['cameraDistance'] }} m at {{ $framing['cameraHeight'] }} m ·
                    target {{ $framing['targetHeight'] }} m · field of view {{ $framing['fieldOfView'] }}°
                </p>
            </div>

            <div class="mt-6 grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
                @foreach ($fields as $name => [$label, $placeholder, $step])
                    <x-admin.field :name="$name" :label="$label">
                        <input id="{{ $name }}" name="{{ $name }}" type="number" step="{{ $step }}" class="admin-field"
                               value="{{ old($name, $settings?->{$name}) }}" placeholder="{{ $placeholder }}" data-framing-field="{{ $name }}"
                               @error($name) aria-invalid="true" @enderror>
                    </x-admin.field>
                @endforeach
            </div>

            <div class="mt-6 flex flex-wrap items-baseline gap-6">
                <button type="submit" class="admin-button">Save framing</button>
                <p class="text-xs text-muted">Used by the vehicle page's studio as soon as it is saved.</p>
            </div>
        </form>
    @endif
</section>
