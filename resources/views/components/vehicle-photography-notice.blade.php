{{--
    Shown where a vehicle has no verified photograph of a kind
    (concept: components/vehicles/VehiclePhotographyNotice.tsx).

    <x-vehicle-photography-notice :model="$vehicle->model" type="interior" />

    $type: "exterior" or "interior". No unrelated photograph is ever substituted.
    The <!-- --> markers split the text exactly as React did, so the letters line up identically.
--}}
@props(['model', 'type'])

<div class="grid min-h-80 place-items-center border border-border bg-[#101010] p-8 text-center md:min-h-[480px]">
    <div class="max-w-md">
        @if ($type === 'interior')
            <x-icon name="camera" :stroke-width="1.2" class="mx-auto text-red" />
        @else
            <x-icon name="images" :stroke-width="1.2" class="mx-auto text-red" />
        @endif
        <p class="tech-label mt-6 text-red">Photography acquisition pending</p>
        <h3 class="mt-4 font-display text-4xl uppercase">Exact <!-- -->{{ $model }}<!-- --> <!-- -->{{ $type }}<!-- --> required.</h3>
        <p class="mt-5 text-xs leading-6 text-muted">No generation-verified, reusable <!-- -->{{ $type }}<!-- --> photographs passed the current asset audit. An unrelated vehicle has deliberately not been substituted.</p>
    </div>
</div>
