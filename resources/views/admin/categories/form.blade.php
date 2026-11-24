{{--
    The category fields, shared by create.blade.php and edit.blade.php.
    old('name', $category->name): after a failed validation the typed value
    comes back; otherwise the saved value (empty for a new category).
--}}
<div class="grid gap-8 md:grid-cols-2">
    <x-admin.field name="name" label="Name" hint="Shown in menus and on the homepage card, e.g. “Luxury Cars”.">
        <input id="name" name="name" class="admin-field" value="{{ old('name', $category->name) }}" required maxlength="255"
               @error('name') aria-invalid="true" @enderror>
    </x-admin.field>

    <x-admin.field name="slug" label="Slug"
        hint="The web address: /categories/{{ $category->slug ?: 'your-slug' }}. Leave empty to create it from the name. Changing it changes the page’s address.">
        <input id="slug" name="slug" class="admin-field font-mono" value="{{ old('slug', $category->slug) }}" maxlength="255"
               @error('slug') aria-invalid="true" @enderror>
    </x-admin.field>

    <x-admin.field name="headline" label="Headline" hint="The large title of the category page.">
        <input id="headline" name="headline" class="admin-field" value="{{ old('headline', $category->headline) }}" required maxlength="255"
               @error('headline') aria-invalid="true" @enderror>
    </x-admin.field>

    <x-admin.field name="chapter_title" label="Homepage chapter title" hint="The title on the homepage card, e.g. “The art of luxury.”">
        <input id="chapter_title" name="chapter_title" class="admin-field" value="{{ old('chapter_title', $category->chapter_title) }}" required maxlength="255"
               @error('chapter_title') aria-invalid="true" @enderror>
    </x-admin.field>

    <x-admin.field name="intro" label="Introduction" class="md:col-span-2" hint="One supporting sentence under the headline.">
        <textarea id="intro" name="intro" class="admin-field min-h-24" required maxlength="255"
                  @error('intro') aria-invalid="true" @enderror>{{ old('intro', $category->intro) }}</textarea>
    </x-admin.field>

    <x-admin.field name="title_style" label="Title typeface" hint="Luxury uses the serif face; the other collections the condensed display face.">
        <select id="title_style" name="title_style" class="admin-field" @error('title_style') aria-invalid="true" @enderror>
            @foreach (['condensed' => 'Condensed display (Barlow Condensed)', 'serif' => 'Serif (Cormorant Garamond)'] as $value => $label)
                <option value="{{ $value }}" @selected(old('title_style', $category->title_style) === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </x-admin.field>

    <x-admin.field name="sort_order" label="Order" hint="Position on the homepage and in the menus (1 = first).">
        <input id="sort_order" name="sort_order" type="number" min="1" max="999" class="admin-field"
               value="{{ old('sort_order', $category->sort_order) }}" required @error('sort_order') aria-invalid="true" @enderror>
    </x-admin.field>

    <x-admin.field name="hero_image_path" label="Header photograph"
        hint="One of the site’s approved photographs. Uploading new photographs arrives with photo management.">
        <select id="hero_image_path" name="hero_image_path" class="admin-field" @error('hero_image_path') aria-invalid="true" @enderror>
            <option value="">Choose a photograph…</option>
            @foreach ($heroImages as $path)
                <option value="{{ $path }}" @selected(old('hero_image_path', $category->hero_image_path) === $path)>{{ $path }}</option>
            @endforeach
        </select>
    </x-admin.field>

    <x-admin.field name="hero_image_alt" label="Photograph description (alt text)" hint="Describes the photograph for screen readers.">
        <input id="hero_image_alt" name="hero_image_alt" class="admin-field" value="{{ old('hero_image_alt', $category->hero_image_alt) }}" required maxlength="255"
               @error('hero_image_alt') aria-invalid="true" @enderror>
    </x-admin.field>
</div>
