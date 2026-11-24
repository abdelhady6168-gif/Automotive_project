{{--
    Photograph fields, shared by create.blade.php and edit.blade.php.
    The <form> around it must have enctype="multipart/form-data", otherwise
    the browser sends only the file NAME instead of the file itself.
    $sources and $licenses: values already in use, offered as suggestions.
--}}
@php($creating = ! $image->exists)

<div class="grid gap-8 md:grid-cols-2">
    <x-admin.field name="photo" :label="$creating ? 'Photograph' : 'Replace the file (optional)'" class="md:col-span-2"
        hint="JPEG, PNG or WebP, at most 5 MB, at least 1,200 pixels wide. The image is stored exactly as uploaded (no resizing).">
        <input id="photo" name="photo" type="file" class="admin-field file:mr-4 file:cursor-pointer file:border-0 file:bg-white/10 file:px-4 file:py-2 file:text-xs file:uppercase file:tracking-[.16em] file:text-white"
               accept="image/jpeg,image/png,image/webp" @required($creating) data-image-preview="#photo-preview"
               @error('photo') aria-invalid="true" @enderror>
        <figure class="mt-4" id="photo-preview" hidden>
            <img alt="Preview of the chosen photograph" class="max-h-72 border border-border object-contain">
            <figcaption class="admin-hint"></figcaption>
        </figure>
    </x-admin.field>

    <x-admin.field name="type" label="Type" hint="Exterior and interior photographs each have their own order. The type cannot be changed afterwards.">
        @if ($creating)
            <select id="type" name="type" class="admin-field" required @error('type') aria-invalid="true" @enderror>
                @foreach (['exterior' => 'Exterior', 'interior' => 'Interior'] as $value => $label)
                    <option value="{{ $value }}" @selected(old('type', $image->type) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        @else
            <p id="type" class="admin-field text-white/60">{{ ucfirst($image->type) }} · position {{ $image->sort_order }}</p>
        @endif
    </x-admin.field>

    <x-admin.text-input name="alt" label="Description (alt text)" :value="$image->alt"
        hint="What the photograph shows, for screen readers and the image credits." />

    <x-admin.text-input name="creator" label="Creator" :value="$image->creator" hint="The photographer or author, as the source credits them." />

    <x-admin.field name="source_name" label="Source">
        <input id="source_name" name="source_name" class="admin-field" list="source-suggestions" required maxlength="255"
               value="{{ old('source_name', $image->source_name) }}" @error('source_name') aria-invalid="true" @enderror>
        <datalist id="source-suggestions">
            @foreach ($sources as $source)<option value="{{ $source }}">@endforeach
        </datalist>
    </x-admin.field>

    <x-admin.field name="source_url" label="Source address" hint="The page where the photograph and its licence are published.">
        <input id="source_url" name="source_url" type="url" class="admin-field" required maxlength="500"
               value="{{ old('source_url', $image->source_url) }}" @error('source_url') aria-invalid="true" @enderror>
    </x-admin.field>

    <x-admin.field name="license" label="Licence" hint="e.g. CC BY-SA 4.0. Only use photographs whose licence allows this use.">
        <input id="license" name="license" class="admin-field" list="license-suggestions" required maxlength="255"
               value="{{ old('license', $image->license) }}" @error('license') aria-invalid="true" @enderror>
        <datalist id="license-suggestions">
            @foreach ($licenses as $license)<option value="{{ $license }}">@endforeach
        </datalist>
    </x-admin.field>
</div>
