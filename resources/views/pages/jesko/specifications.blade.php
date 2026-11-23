{{-- 10 / Technical record: the numbered rows come from vehicle_experiences.specifications. --}}
<section class="bg-green py-28 md:py-40">
    <div class="page-shell">
        <x-section-title index="10" eyebrow="Technical record" title="Numbers with" italic="purpose." />
        <div class="mt-20 border-t border-border">
            @foreach ($experience->specifications as $specification)
                <div class="grid grid-cols-[2.5rem_1fr] gap-4 border-b border-border py-6 md:grid-cols-[.2fr_.8fr_1fr] md:items-baseline">
                    {{-- "01"–"09": a written 0 followed by the row number, as in the concept. --}}
                    <span class="tech-label text-red">0<!-- -->{{ $loop->iteration }}</span>
                    <span class="tech-label text-muted">{{ $specification['label'] }}</span>
                    <strong class="col-start-2 font-display text-3xl font-medium uppercase md:col-start-3 md:text-5xl">{{ $specification['value'] }}</strong>
                </div>
            @endforeach
        </div>
    </div>
</section>
