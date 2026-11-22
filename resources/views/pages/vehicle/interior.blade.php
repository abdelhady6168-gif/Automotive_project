{{-- 04 / Interior experience: title and text from the database, the first interior photograph (or the notice). --}}
<section class="{{ $tone->surfaceClass() }} py-28 md:py-40">
    <div class="page-shell">
        <div class="grid gap-12 lg:grid-cols-[.7fr_1.3fr] lg:items-end">
            <x-section-title index="04" eyebrow="Interior experience" :title="$vehicle->interior_title" />
            <p class="max-w-2xl text-sm leading-7 text-white/65">{{ $vehicle->interior_text }}</p>
        </div>
        <div class="mt-16">
            @if ($interiorImage)
                <x-vehicle-image-figure :image="$interiorImage" class="min-h-[64vw] md:min-h-[760px]" />
            @else
                <x-vehicle-photography-notice :model="$vehicle->model" type="interior" />
            @endif
        </div>
    </div>
</section>
