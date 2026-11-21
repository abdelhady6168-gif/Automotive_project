{{--
    Manufacturer page (concept: src/pages/PorschePage.tsx), shared by every manufacturer.
    Data comes from ManufacturerController@show:
      $manufacturer  name, sort_order, founded_year, founder, home_city
      $page          ManufacturerPage: texts and photographs (manufacturer_pages table)
      $milestones    the timeline (manufacturer_milestones table)
      $vehicles      the collection (VehicleService)
--}}
<x-layouts.app>
    <div class="bg-[#111]">
        @include('pages.manufacturer.hero')
        @include('pages.manufacturer.origin')
        @include('pages.manufacturer.timeline')
        @include('pages.manufacturer.philosophy')
        @include('pages.manufacturer.collection')
    </div>
</x-layouts.app>
