{{--
    A labelled form field with its validation message.

    <x-admin.field name="headline" label="Headline" hint="Optional help text">
        <input id="headline" name="headline" class="admin-field" value="…" @error('headline') aria-invalid="true" @enderror>
    </x-admin.field>

    The control itself is written in the slot, so inputs, text areas and
    drop-downs all share the same label, hint and error layout.
    $errors is Laravel's list of validation messages for the last submission.
--}}
@props(['name', 'label', 'hint' => null])

<div {{ $attributes }}>
    <label for="{{ $name }}" class="tech-label text-muted">{{ $label }}</label>
    {{ $slot }}
    @if ($hint)
        <p class="admin-hint">{{ $hint }}</p>
    @endif
    @error($name)
        <p class="admin-error" role="alert">{{ $message }}</p>
    @enderror
</div>
