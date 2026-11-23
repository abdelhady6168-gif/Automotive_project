{{--
    The Jesko's dedicated experience page (concept: src/pages/JeskoPage.tsx).
    Data comes from VehicleController@show (its experience() method):
      $vehicle       the Jesko with its manufacturer, category and photographs
      $experience    App\Models\VehicleExperience: the page's texts and lists
      $experience3D  the 3D model and the eight captions (Vehicle3DService)
      $related       [['vehicle' => Vehicle, 'text' => editorial text], …]
--}}
<x-layouts.app>
    <div class="bg-charcoal">
        @include('pages.jesko.hero')
        @include('pages.jesko.experience')
        @include('pages.jesko.brief')
        @include('pages.jesko.specifications')
        @include('pages.jesko.photography')
        @include('pages.jesko.interior')
        @include('pages.jesko.related')
    </div>
</x-layouts.app>
