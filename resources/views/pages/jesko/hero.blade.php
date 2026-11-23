{{-- Hero: title, tagline, three facts and the authenticity disclosure for the 3D model. --}}
<section class="relative flex min-h-[100svh] items-end overflow-hidden bg-black pb-14 pt-32 md:pb-20">
    <div class="absolute inset-0 opacity-60 [background:radial-gradient(circle_at_68%_45%,#321010_0%,#0a0a0a_28%,#000_67%)]"></div>
    <div class="absolute inset-x-0 bottom-[30%] h-px bg-gradient-to-r from-transparent via-red/70 to-transparent"></div>
    <div class="page-shell relative">
        {{-- "13": the vehicle's place in the collection. --}}
        <p class="tech-label text-red">Vehicle experience / {{ str_pad($vehicle->sort_order, 2, '0', STR_PAD_LEFT) }}</p>
        <h1 class="display-title mt-8">{{ $vehicle->model }}.</h1>
        <div class="mt-10 grid gap-8 border-t border-white/20 pt-6 md:grid-cols-[1fr_1fr]">
            <p class="max-w-xl font-serif text-2xl leading-9">{{ $experience->tagline }}</p>
            <div class="grid grid-cols-3 gap-4">
                @foreach ($experience->hero_facts as $fact)
                    <div>
                        <span class="tech-label text-muted">{{ $fact['label'] }}</span>
                        <strong class="mt-2 block font-display text-2xl">{{ $fact['value'] }}</strong>
                    </div>
                @endforeach
            </div>
        </div>
        <div class="mt-10 max-w-2xl border-l border-red bg-white/[.03] p-5">
            <p class="tech-label text-red">Authenticity disclosure</p>
            <p class="mt-3 text-xs leading-6 text-white/65">{{ $experience->authenticity_disclosure }}</p>
        </div>
    </div>
</section>
