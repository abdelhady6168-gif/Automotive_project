{{--
    A labelled, required one-line text field (wraps x-admin.field).

    <x-admin.text-input name="torque" label="Torque" :value="$vehicle->torque" :max="50" hint="…" />

    old($name, $value): after a failed validation the typed value comes back,
    otherwise the saved value is shown.
--}}
@props(['name', 'label', 'value' => null, 'max' => 255, 'hint' => null])

<x-admin.field :name="$name" :label="$label" :hint="$hint" {{ $attributes->only('class') }}>
    <input id="{{ $name }}" name="{{ $name }}" class="admin-field" value="{{ old($name, $value) }}" maxlength="{{ $max }}" required
           @error($name) aria-invalid="true" @enderror>
</x-admin.field>
