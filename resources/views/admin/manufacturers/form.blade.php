{{-- The manufacturer fields, shared by create.blade.php and edit.blade.php. --}}
@php($hasPageContent = $manufacturer->exists && $manufacturer->page()->exists())

<div class="grid gap-8 md:grid-cols-2">
    <x-admin.field name="name" label="Name" hint="As written on the website, e.g. “Aston Martin”.">
        <input id="name" name="name" class="admin-field" value="{{ old('name', $manufacturer->name) }}" required maxlength="255"
               @error('name') aria-invalid="true" @enderror>
    </x-admin.field>

    <x-admin.field name="slug" label="Slug"
        hint="Used in the manufacturer page’s address and in the vehicle filters. Leave empty to create it from the name.">
        <input id="slug" name="slug" class="admin-field font-mono" value="{{ old('slug', $manufacturer->slug) }}" maxlength="255"
               @error('slug') aria-invalid="true" @enderror>
    </x-admin.field>

    <x-admin.field name="sort_order" label="Order" hint="Position in the homepage’s numbered list (1 = first).">
        <input id="sort_order" name="sort_order" type="number" min="1" max="999" class="admin-field"
               value="{{ old('sort_order', $manufacturer->sort_order) }}" required @error('sort_order') aria-invalid="true" @enderror>
    </x-admin.field>

    <x-admin.field name="has_page" label="Manufacturer page"
        :hint="$hasPageContent
            ? 'When published, the homepage links to /manufacturers/'.$manufacturer->slug.'.'
            : 'No page content has been written for this manufacturer yet, so its page cannot be published.'">
        <label class="mt-4 flex items-center gap-3 text-sm">
            {{-- Hidden 0 first: an unticked checkbox sends nothing, so the 0 is what arrives. --}}
            <input type="hidden" name="has_page" value="0">
            <input id="has_page" type="checkbox" name="has_page" value="1" class="size-4 accent-red"
                   @checked(old('has_page', $manufacturer->has_page)) @disabled(! $hasPageContent && ! old('has_page', $manufacturer->has_page))>
            Published
        </label>
    </x-admin.field>

    <x-admin.field name="founded_year" label="Founded" hint="Required while the manufacturer page is published (shown in its header).">
        <input id="founded_year" name="founded_year" type="number" min="1800" max="{{ now()->year }}" class="admin-field"
               value="{{ old('founded_year', $manufacturer->founded_year) }}" @error('founded_year') aria-invalid="true" @enderror>
    </x-admin.field>

    <x-admin.field name="founder" label="Founder">
        <input id="founder" name="founder" class="admin-field" value="{{ old('founder', $manufacturer->founder) }}" maxlength="255"
               @error('founder') aria-invalid="true" @enderror>
    </x-admin.field>

    <x-admin.field name="home_city" label="Home city">
        <input id="home_city" name="home_city" class="admin-field" value="{{ old('home_city', $manufacturer->home_city) }}" maxlength="255"
               @error('home_city') aria-invalid="true" @enderror>
    </x-admin.field>
</div>
