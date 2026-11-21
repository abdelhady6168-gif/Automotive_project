{{--
    Vehicle directory: the complete archive (concept: src/pages/VehicleDirectoryPage.tsx).
    Data comes from VehicleController@index.
--}}
<x-layouts.app>
    <div class="bg-charcoal">
        @include('pages.vehicle-directory.intro')
        @include('pages.vehicle-directory.archive')
    </div>
</x-layouts.app>
