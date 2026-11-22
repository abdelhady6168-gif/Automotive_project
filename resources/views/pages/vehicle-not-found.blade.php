{{--
    Unknown vehicle slug (concept: the "Vehicle not found" branch of src/pages/VehiclePage.tsx).
    Returned with status 404 by the missing() handler on the vehicles.show route.
--}}
<x-layouts.app>
    <section class="page-shell flex min-h-[80svh] items-center pt-24">
        <div>
            <p class="tech-label text-red">Vehicle not found</p>
            <h1 class="display-title mt-6">
                Unknown
                <br>
                machine.
            </h1>
            <a class="text-link mt-8" href="{{ route('home') }}">Return home</a>
        </div>
    </section>
</x-layouts.app>
