{{--
    The Jesko's eight-scene 3D experience (concept: src/components/three/JeskoExperience.tsx).
    Same structure as the shared studio (pages/vehicle/studio.blade.php): an
    800svh section whose sticky inner box shows the canvas and the caption.
    The script (resources/js/site/vehicle-studio.js) starts the 3D scene and
    downloads the model only when this section starts to enter the screen.

    The "3D asset status" box shows the loading progress and disappears once
    the car is on the plinth. Its messages are kept here, in Blade.
--}}
@php
    $loadingText = "Loading {$vehicle->generation} model…";
    $errorText = "The {$vehicle->generation} model could not be loaded. The studio and camera sequence remain available.";
    $firstScene = $experience3D['scenes'][0];
@endphp

<section class="relative h-[800svh] bg-black" aria-label="{{ $vehicle->model }} eight-scene scroll study" data-vehicle-studio="jesko">
    <div class="sticky top-0 h-[100svh] overflow-hidden">
        {{-- The Three.js canvas is added here. --}}
        <div class="absolute inset-0" data-studio-canvas></div>
        <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_center,transparent_20%,rgba(0,0,0,.3)_72%,rgba(0,0,0,.8)_100%)]"></div>
        <div class="page-shell pointer-events-none relative flex h-full items-end pb-12 pt-24 md:items-center md:pb-0">
            <div class="max-w-md border-l border-red pl-6 md:ml-auto md:w-[34%]">
                <div class="tech-label text-red" data-scene-number>01<!-- --> / 08</div>
                <h2 class="mt-4 font-display text-5xl uppercase leading-[.85] md:text-7xl" data-scene-title>{{ $firstScene['title'] }}</h2>
                <p class="mt-5 text-sm leading-7 text-white/65" data-scene-copy>{{ $firstScene['copy'] }}</p>
                <p class="mt-6 font-display text-2xl text-white" data-scene-stat>{{ $firstScene['stat'] }}</p>
            </div>
        </div>
        <div class="absolute bottom-0 left-0 h-[2px] bg-red transition-[width] duration-100" style="width: 0%" data-studio-progress></div>
        <div class="absolute left-4 top-24 max-w-[15rem] border border-red/50 bg-black/75 p-4 backdrop-blur md:left-10 md:top-28"
            role="status" data-model-status data-loading-text="{{ $loadingText }}" data-error-text="{{ $errorText }}">
            <p class="tech-label text-red">3D asset status</p>
            {{-- Without an available model file, the error message is shown straight away. --}}
            <p class="mt-2 text-[11px] leading-5 text-white/70" data-model-status-text>{{ $experience3D['modelAvailable'] ? "{$loadingText} 0%" : $errorText }}</p>
        </div>
    </div>
    {{-- Model URL and captions for the script. @json escapes the data safely for HTML. --}}
    <script type="application/json" data-studio-config>@json($experience3D)</script>
</section>
