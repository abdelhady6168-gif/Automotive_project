{{--
    Vehicle page (concept: src/pages/VehiclePage.tsx), shared by every vehicle
    except the Jesko, which has its own 3D experience page.
    Data comes from VehicleController@show:
      $vehicle          the Vehicle with its manufacturer, category and photographs
      $tone             App\Enums\VehicleTone: background colour, heading typeface, label
      $heroImage, $designImages, $exteriorGallery, $interiorImage, $interiorGallery
                        the photographs, split over the page as in the concept
      $related          up to three related vehicles
      $studio           the eight-scene 3D studio (Vehicle3DService), or null
    Sections without photographs show the concept's "Photography acquisition
    pending" notice (05 and 06 are left out entirely, as in the concept).
--}}
<x-layouts.app>
    <div class="bg-charcoal">
        @include('pages.vehicle.hero')
        @include('pages.vehicle.studio')
        @include('pages.vehicle.idea')
        @include('pages.vehicle.design')
        @include('pages.vehicle.specifications')
        @include('pages.vehicle.interior')
        @include('pages.vehicle.exterior-gallery')
        @include('pages.vehicle.interior-gallery')
        @include('pages.vehicle.related')
    </div>
</x-layouts.app>
