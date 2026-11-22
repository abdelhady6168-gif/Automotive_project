{{-- 03 / Technical record: seven numbered rows, values from the vehicles table. --}}
@php
    $specifications = [
        'Powertrain' => $vehicle->powertrain,
        'Power' => $vehicle->power,
        'Torque' => $vehicle->torque,
        '0–60 MPH' => $vehicle->acceleration,
        'Top speed' => $vehicle->top_speed,
        'Transmission' => $vehicle->transmission,
        'Drivetrain' => $vehicle->drivetrain,
    ];
@endphp

<section class="border-y border-border bg-[#101010] py-28 md:py-40">
    <div class="page-shell">
        <div class="flex items-end justify-between gap-8">
            <x-section-title index="03" eyebrow="Technical record" title="Performance," italic="measured." />
            <x-icon name="gauge" :size="56" :stroke-width="1" class="hidden text-red md:block" />
        </div>
        <div class="mt-20 border-t border-border">
            @foreach ($specifications as $label => $value)
                <div class="grid grid-cols-[2.5rem_1fr] gap-4 border-b border-border py-6 md:grid-cols-[.15fr_.55fr_1fr] md:items-baseline">
                    <span class="tech-label text-red">{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                    <span class="tech-label text-muted">{{ $label }}</span>
                    <strong class="col-start-2 font-display text-3xl font-medium uppercase md:col-start-3 md:text-5xl">{{ $value }}</strong>
                </div>
            @endforeach
        </div>
    </div>
</section>
