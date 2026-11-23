{{--
    12 / Inside the machine. There is no verified Jesko Attack interior
    photograph yet, so the concept's notice is shown; once interior
    photographs are added to vehicle_images they appear here instead.
--}}
<section class="border-y border-border bg-[#101010] py-28 md:py-40">
    <div class="page-shell">
        <p class="tech-label text-red">12 / Inside the machine</p>
        @if ($vehicle->interiorImages->isNotEmpty())
            <div class="mt-10 grid gap-2 md:grid-cols-2">
                @foreach ($vehicle->interiorImages as $image)
                    <x-vehicle-image-figure :image="$image"
                        :class="$loop->first ? 'min-h-[52vw] md:col-span-2 md:min-h-[720px]' : 'min-h-[48vw] md:min-h-[520px]'" />
                @endforeach
            </div>
        @else
            <div class="mt-10">
                <x-vehicle-photography-notice :model="$vehicle->generation" type="interior" />
            </div>
        @endif
    </div>
</section>
