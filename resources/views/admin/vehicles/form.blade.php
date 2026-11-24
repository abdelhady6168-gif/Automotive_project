{{--
    The vehicle fields, shared by create.blade.php and edit.blade.php, in the
    same groups as the details page. $manufacturers, $categories and $tones
    fill the drop-downs (Admin\VehicleController::formOptions()).
    old('field', $vehicle->field): the value just typed after a failed
    validation, otherwise the saved value.
--}}
@php($creating = ! $vehicle->exists)

{{-- 01 Identity --}}
<fieldset class="mb-12">
    <legend class="tech-label mb-6 flex items-center gap-3 text-muted"><span class="text-red">01</span><span class="h-px w-8 bg-border"></span> Identity</legend>
    <div class="grid gap-8 md:grid-cols-2">
        <x-admin.field name="manufacturer_id" label="Manufacturer">
            <select id="manufacturer_id" name="manufacturer_id" class="admin-field" required @error('manufacturer_id') aria-invalid="true" @enderror>
                <option value="">Choose a manufacturer…</option>
                @foreach ($manufacturers as $manufacturer)
                    <option value="{{ $manufacturer->id }}" @selected((int) old('manufacturer_id', $vehicle->manufacturer_id) === $manufacturer->id)>{{ $manufacturer->name }}</option>
                @endforeach
            </select>
        </x-admin.field>

        <x-admin.field name="category_id" label="Category">
            <select id="category_id" name="category_id" class="admin-field" required @error('category_id') aria-invalid="true" @enderror>
                <option value="">Choose a category…</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((int) old('category_id', $vehicle->category_id) === $category->id)>{{ $category->name }}</option>
                @endforeach
            </select>
        </x-admin.field>

        <x-admin.text-input name="model" label="Model" :value="$vehicle->model" :max="100" hint="Without the manufacturer, e.g. “M4 CSL”." />

        @if ($creating)
            <x-admin.field name="slug" label="Slug"
                hint="The web address /vehicles/…. Leave empty to create it from manufacturer and model (e.g. bmw-m4-csl). It cannot be changed later.">
                <input id="slug" name="slug" class="admin-field font-mono" value="{{ old('slug') }}" maxlength="255"
                       @error('slug') aria-invalid="true" @enderror>
            </x-admin.field>
        @else
            <x-admin.field name="slug" label="Slug"
                hint="Locked: the 3D settings and some links refer to vehicles by slug. It can be unlocked once 3D settings use vehicle IDs (Stage 7D).">
                <p id="slug" class="admin-field font-mono text-white/60">{{ $vehicle->slug }}</p>
            </x-admin.field>
        @endif

        <x-admin.text-input name="generation" label="Generation" :value="$vehicle->generation" :max="100" hint="Shown in the hero, e.g. “2024–present”." />

        <x-admin.field name="tone" label="Tone" hint="Sets the page’s background colour, heading typeface and section label.">
            <select id="tone" name="tone" class="admin-field" required @error('tone') aria-invalid="true" @enderror>
                <option value="">Choose a tone…</option>
                @foreach ($tones as $tone)
                    <option value="{{ $tone->value }}" @selected(old('tone', $vehicle->tone) === $tone->value)>{{ ucfirst($tone->value) }} — {{ $tone->label() }}</option>
                @endforeach
            </select>
        </x-admin.field>

        <x-admin.field name="sort_order" label="Order" hint="Position in the collection (1 = first).">
            <input id="sort_order" name="sort_order" type="number" min="1" max="999" class="admin-field" required
                   value="{{ old('sort_order', $vehicle->sort_order) }}" @error('sort_order') aria-invalid="true" @enderror>
        </x-admin.field>

        <x-admin.field name="has_3d_experience" label="Dedicated 3D experience"
            hint="Read-only. Only the Jesko has a dedicated experience; 3D settings are managed in Stage 7D.">
            <p id="has_3d_experience" class="admin-field text-white/60">{{ $vehicle->has_3d_experience ? 'Yes' : 'No' }}</p>
        </x-admin.field>
    </div>
</fieldset>

{{-- 02 Headline figures --}}
<fieldset class="mb-12">
    <legend class="tech-label mb-6 flex items-center gap-3 text-muted"><span class="text-red">02</span><span class="h-px w-8 bg-border"></span> Headline figures</legend>
    <div class="grid gap-8 md:grid-cols-2">
        <x-admin.text-input name="power" label="Power (as shown)" :value="$vehicle->power" :max="50" hint="e.g. “671 HP”." />

        <x-admin.field name="power_hp" label="Horsepower number" hint="The same figure as a number (671), used to sort by power.">
            <input id="power_hp" name="power_hp" type="number" min="1" max="5000" class="admin-field" required
                   value="{{ old('power_hp', $vehicle->power_hp) }}" @error('power_hp') aria-invalid="true" @enderror>
        </x-admin.field>

        <x-admin.text-input name="acceleration" label="0–60 MPH" :value="$vehicle->acceleration" :max="50" hint="e.g. “3.5 S”. Use “—” if no verified figure exists." />

        <x-admin.text-input name="top_speed" label="Top speed" :value="$vehicle->top_speed" :max="50" hint="e.g. “202 MPH”." />
    </div>
</fieldset>

{{-- 03 Technical specifications --}}
<fieldset class="mb-12">
    <legend class="tech-label mb-6 flex items-center gap-3 text-muted"><span class="text-red">03</span><span class="h-px w-8 bg-border"></span> Technical specifications</legend>
    <div class="grid gap-8 md:grid-cols-2">
        <x-admin.text-input name="powertrain" label="Powertrain" :value="$vehicle->powertrain" hint="e.g. “4.0-litre twin-turbo V8”." />
        <x-admin.text-input name="torque" label="Torque" :value="$vehicle->torque" :max="50" hint="e.g. “590 LB-FT”. Use “—” if no verified figure exists." />
        <x-admin.text-input name="transmission" label="Transmission" :value="$vehicle->transmission" />
        <x-admin.text-input name="drivetrain" label="Drivetrain" :value="$vehicle->drivetrain" />
    </div>
</fieldset>

{{-- 04 Editorial texts --}}
<fieldset>
    <legend class="tech-label mb-6 flex items-center gap-3 text-muted"><span class="text-red">04</span><span class="h-px w-8 bg-border"></span> Editorial texts</legend>
    <div class="grid gap-8 md:grid-cols-2">
        <x-admin.text-input name="descriptor" label="Descriptor" :value="$vehicle->descriptor" hint="One line on vehicle cards and in section 01 of the page, e.g. “The grand tourer, made super.”" />
        <x-admin.text-input name="headline" label="Headline" :value="$vehicle->headline" hint="The large line under the model name in the hero; it also closes the 3D studio’s final scene." />

        @foreach (['design_text' => 'Exterior design', 'engineering_text' => 'Engineering'] as $name => $label)
            <x-admin.field :name="$name" :label="$label" class="md:col-span-2">
                <textarea id="{{ $name }}" name="{{ $name }}" class="admin-field" required maxlength="1000"
                          @error($name) aria-invalid="true" @enderror>{{ old($name, $vehicle->{$name}) }}</textarea>
            </x-admin.field>
        @endforeach

        <x-admin.text-input name="interior_title" label="Interior title" :value="$vehicle->interior_title" class="md:col-span-2" hint="The title of section 04, “Interior experience”." />

        <x-admin.field name="interior_text" label="Interior text" class="md:col-span-2">
            <textarea id="interior_text" name="interior_text" class="admin-field" required maxlength="1000"
                      @error('interior_text') aria-invalid="true" @enderror>{{ old('interior_text', $vehicle->interior_text) }}</textarea>
        </x-admin.field>
    </div>
</fieldset>
