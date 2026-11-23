{{--
    The eight-scene 3D studio (concept: src/components/three/Vehicle3DExperience.tsx).
    $studio comes from App\Services\Vehicle3DService::studioFor().

    The section is 800svh tall; its inner box sticks to the screen while the
    visitor scrolls through it, and the scroll position (0–1) chooses the
    camera position and the caption. Blade renders the first caption; the
    script (resources/js/site/vehicle-studio.js) changes it while scrolling
    and starts the Three.js scene when the section comes near the screen.
--}}
@if ($studio)
    <section class="relative h-[800svh] bg-black"
        aria-label="{{ $vehicle->manufacturer->name }} {{ $vehicle->model }} eight-scene 3D study"
        data-vehicle-studio="studio">
        <div class="sticky top-0 h-[100svh] overflow-hidden">
            {{-- The Three.js canvas is added here. --}}
            <div class="absolute inset-0" data-studio-canvas></div>
            {{-- Shown while the 3D code loads (the concept's "Preparing 3D studio" placeholder). --}}
            <div class="absolute inset-0 grid place-items-center" data-studio-preparing hidden>
                <p class="tech-label text-muted">Preparing 3D studio</p>
            </div>
            <div class="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_center,transparent_20%,rgba(0,0,0,.3)_72%,rgba(0,0,0,.8)_100%)]"></div>
            <div class="page-shell pointer-events-none relative flex h-full items-end pb-12 pt-24 md:items-center md:pb-0">
                <div class="max-w-md border-l border-red pl-6 md:ml-auto md:w-[34%]">
                    <div class="tech-label text-red" data-scene-number>01<!-- --> / 08</div>
                    <h2 class="mt-4 font-display text-5xl uppercase leading-[.85] md:text-7xl" data-scene-title>{{ $studio['scenes'][0]['title'] }}</h2>
                    <p class="mt-5 line-clamp-3 text-sm leading-7 text-white/65" data-scene-copy>{{ $studio['scenes'][0]['copy'] }}</p>
                    <p class="mt-6 font-display text-2xl uppercase text-white" data-scene-stat>{{ $studio['scenes'][0]['stat'] }}</p>
                </div>
            </div>
            <div class="absolute bottom-0 left-0 h-[2px] bg-red transition-[width] duration-100" style="width: 0%" data-studio-progress></div>
            @unless ($studio['modelAvailable'])
                {{-- No real model yet: the studio and camera sequence still play, with no substitute car. --}}
                <div class="absolute left-4 top-24 max-w-[16rem] border border-red/50 bg-black/75 p-4 backdrop-blur md:left-10 md:top-28">
                    <p class="tech-label text-red">3D model reserved</p>
                    <p class="mt-2 text-[11px] leading-5 text-white/70">The dedicated studio and camera sequence are ready. No approved<!-- --> <!-- -->{{ $vehicle->model }}<!-- --> model is installed; no substitute is shown.</p>
                    <p class="mt-3 break-all font-mono text-[9px] leading-4 text-white/35">{{ $studio['modelPath'] }}</p>
                </div>
            @endunless
        </div>
        {{-- Settings and captions for the script. @json escapes the data safely for HTML. --}}
        <script type="application/json" data-studio-config>@json($studio)</script>
    </section>
@endif
