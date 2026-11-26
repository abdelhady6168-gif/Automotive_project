{{--
    Public studio lighting (vehicle_3d_settings.reflection_brightness): how
    strongly this vehicle's car reflects the studio's light panels on the
    PUBLIC page. A multiplier of the default strength (0.42 rising to 0.50
    while scrolling). Only the car is affected, not the room, plinth or floor.
    Empty (NULL) = the default 1.00×; "Reset to default" stores NULL again.
    Separate from the preview's own Lighting slider, which is not saved.
    Not used by a dedicated experience (the Jesko).
    Part of admin/models/show.blade.php.
--}}
@php
    use App\Models\Vehicle3DSetting as S;

    $saved = $settings?->reflection_brightness;
    $current = old('reflection_brightness', $saved ?? S::REFLECTION_BRIGHTNESS_DEFAULT);
    $range = fn (float $value) => number_format($value, 2).'× · '.number_format(S::REFLECTION_INTENSITY_START * $value, 2).'–'.number_format(S::REFLECTION_INTENSITY_END * $value, 2);
@endphp

<section aria-labelledby="lighting-title">
    <h3 id="lighting-title" class="admin-subheading">Public studio lighting</h3>

    @if ($vehicle->has_3d_experience)
        <p class="admin-panel px-6 py-6 text-sm leading-6 text-muted">
            This vehicle has a dedicated 3D experience; its lighting is authored in
            <code class="font-mono text-xs text-white/70">resources/js/three/jesko-experience.js</code> and is not changed here.
        </p>
    @else
        <form method="POST" action="{{ route('admin.models.lighting', $vehicle) }}" class="admin-panel p-6" data-lighting-form
              data-start="{{ S::REFLECTION_INTENSITY_START }}" data-end="{{ S::REFLECTION_INTENSITY_END }}">
            @csrf
            @method('PUT')
            <p class="text-sm leading-6 text-muted">
                How brightly the car reflects the studio lights on the public vehicle page. 1.00× is the default
                (reflection strength 0.42 rising to 0.50 while scrolling). Only the car changes; the dark studio,
                floor and plinth stay as they are. The preview's Lighting slider above is separate and is not saved.
            </p>

            <div class="mt-6 flex flex-wrap items-center gap-x-5 gap-y-3">
                <label for="reflection_brightness" class="tech-label text-muted">Reflection brightness</label>
                <input id="reflection_brightness" name="reflection_brightness" type="range" autocomplete="off"
                       min="{{ S::REFLECTION_BRIGHTNESS_MIN }}" max="{{ S::REFLECTION_BRIGHTNESS_MAX }}" step="0.05" value="{{ $current }}"
                       class="admin-range w-64" aria-describedby="reflection_brightness_value" data-lighting-slider
                       @error('reflection_brightness') aria-invalid="true" @enderror>
                <output id="reflection_brightness_value" for="reflection_brightness" class="font-mono text-xs text-white" data-lighting-value>{{ $range((float) $current) }}</output>
                <span class="admin-badge" data-tone="{{ $saved === null ? 'not-added' : 'approved' }}">{{ $saved === null ? 'Default' : 'Custom' }}</span>
            </div>
            @error('reflection_brightness')
                <p class="admin-error" role="alert">{{ $message }}</p>
            @enderror

            <div class="mt-6 flex flex-wrap items-baseline gap-6">
                <button type="submit" name="action" value="save" class="admin-button">Save lighting</button>
                <button type="submit" name="action" value="reset" class="admin-action" @disabled($saved === null)>Reset to default</button>
                <p class="text-xs text-muted">Used by the public page as soon as it is saved.</p>
            </div>
        </form>
    @endif
</section>
