{{--
    Adding a model: register a file that is already in public/models, or
    upload a .glb. Both go through the same validation and size rule.
    Part of admin/models/show.blade.php.
--}}
@php use App\Models\VehicleModel; @endphp

{{-- Open while the vehicle has no model; afterwards folded as "Add another model". --}}
<details class="admin-advanced mb-14" id="add-model" @if ($addOpen) open @endif>
    <summary>
        <span id="add-title" class="tech-label flex items-center gap-3 text-muted">
            <span class="text-red">02</span><span class="h-px w-8 bg-border"></span> {{ $originals->isEmpty() ? 'Add a model' : 'Add another model' }}
        </span>
        <span class="mt-2 block text-xs leading-5 text-white/45">
            Step 1. The model is validated straight away. Models larger than {{ VehicleModel::formatBytes($thresholdBytes) }} also get an optimised copy automatically{{ $vehicle->has_3d_experience ? ', except this vehicle, which has a dedicated experience' : '' }}.
        </span>
    </summary>

    <div class="mt-6 grid gap-px border border-border bg-border lg:grid-cols-2">
        {{-- Register: the file stays where it is and is never changed. --}}
        <form method="POST" action="{{ route('admin.models.register', $vehicle) }}" class="flex flex-col gap-6 bg-[#101010] p-6">
            @csrf
            <div>
                <p class="font-display text-2xl uppercase">Register existing model</p>
                <p class="mt-2 text-xs leading-5 text-muted">
                    For a .glb already copied into <code class="font-mono">public/models</code> (any size). The file is used where it is;
                    the Admin Panel never moves, changes or deletes it.
                </p>
            </div>
            <x-admin.field name="path" label="Model file">
                <select id="path" name="path" class="admin-field" @error('path') aria-invalid="true" @enderror @disabled($registrableFiles === [])>
                    @forelse ($registrableFiles as $file)
                        <option value="{{ $file }}" @selected(old('path') === $file)>{{ $file }}</option>
                    @empty
                        <option value="">No unregistered .glb files in public/models</option>
                    @endforelse
                </select>
            </x-admin.field>
            <div class="mt-auto">
                <button type="submit" class="admin-button" @disabled($registrableFiles === []) data-busy-label="Registering and validating…">Register and validate</button>
            </div>
        </form>

        {{-- Upload: stored under a random name in public/uploads/models (Git-ignored). --}}
        <form method="POST" action="{{ route('admin.models.upload', $vehicle) }}" enctype="multipart/form-data" class="flex flex-col gap-6 bg-[#101010] p-6">
            @csrf
            <div>
                <p class="font-display text-2xl uppercase">Upload a model</p>
                <p class="mt-2 text-xs leading-5 text-muted">
                    A self-contained binary glTF (.glb) of up to {{ $uploadMaxMb }} MB. Larger files: copy them into
                    <code class="font-mono">public/models</code> and register them instead.
                </p>
            </div>
            <x-admin.field name="model_file" label="GLB file"
                :hint="'After validation, models larger than '.VehicleModel::formatBytes($thresholdBytes).' are optimised automatically (Balanced). Smaller models can be approved as they are.'">
                <input id="model_file" name="model_file" type="file" accept=".glb,model/gltf-binary" class="admin-field file:mr-4 file:border-0 file:bg-white/10 file:px-3 file:py-1 file:text-xs file:text-white"
                       data-max-bytes="{{ $uploadMaxMb * 1048576 }}" data-max-label="{{ $uploadMaxMb }} MB"
                       @error('model_file') aria-invalid="true" @enderror>
            </x-admin.field>
            <p class="admin-error hidden" role="alert" data-upload-error></p>
            <div class="mt-auto">
                <button type="submit" class="admin-button" data-upload-submit data-busy-label="Uploading and validating…">Upload and validate</button>
            </div>
        </form>
    </div>
</details>
