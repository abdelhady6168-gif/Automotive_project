{{-- Milestone fields, shared by create and edit. The order is set automatically (by year). --}}
<div class="grid gap-8 md:grid-cols-[12rem_1fr]">
    <x-admin.field name="year" label="Year">
        <input id="year" name="year" type="number" min="1800" max="{{ now()->year + 1 }}" class="admin-field"
               value="{{ old('year', $milestone->year) }}" required @error('year') aria-invalid="true" @enderror>
    </x-admin.field>

    <x-admin.field name="title" label="Title" hint="Short, e.g. “The first Porsche”.">
        <input id="title" name="title" class="admin-field" value="{{ old('title', $milestone->title) }}" required maxlength="255"
               @error('title') aria-invalid="true" @enderror>
    </x-admin.field>

    <x-admin.field name="description" label="Description" class="md:col-span-2" hint="One or two sentences, shown under the title on the timeline.">
        <textarea id="description" name="description" class="admin-field" required maxlength="2000"
                  @error('description') aria-invalid="true" @enderror>{{ old('description', $milestone->description) }}</textarea>
    </x-admin.field>
</div>
