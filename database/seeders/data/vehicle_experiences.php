<?php

// Source: concept src/pages/JeskoPage.tsx and src/data/jeskoScenes.ts.
// One entry per vehicle with a dedicated experience page, keyed by the
// vehicle's slug. The shape of each list is validated by
// App\Models\VehicleExperience::rules() when seeding.

return [
    'koenigsegg-jesko' => [
        // Hero
        'tagline' => 'A megacar conceived to erase the boundary between mechanical possibility and imagination.',
        'hero_facts' => [
            ['label' => 'Power', 'value' => '1,600 HP'],
            ['label' => 'Transmission', 'value' => '9-speed'],
            ['label' => 'Origin', 'value' => 'Ängelholm'],
        ],
        'authenticity_disclosure' => 'The following chapter renders a third-party 3D model of the 2024 Koenigsegg Jesko Attack in a real-time studio with a reversible, scroll-controlled camera. It is a digital model for visual study, not factory CAD data, and some details may differ from the production car.',

        // The eight scroll scenes of the 3D experience
        'scenes' => [
            ['title' => 'The Reveal', 'copy' => 'A silhouette engineered around pressure, airflow and impossible velocity.', 'stat' => '1,600 HP'],
            ['title' => 'Front Design', 'copy' => 'Every opening manages heat or air. Nothing is applied without purpose.', 'stat' => '5.0L TWIN-TURBO V8'],
            ['title' => 'Three-Quarter', 'copy' => 'A cab-forward profile wrapped around compact mechanical architecture.', 'stat' => '9-SPEED LST'],
            ['title' => 'Side Profile', 'copy' => 'The body reads as one continuous aerodynamic instrument.', 'stat' => '1,420 KG'],
            ['title' => 'Rear Reveal', 'copy' => 'Downforce, cooling and extraction converge at the rear.', 'stat' => '1,400 KG DOWNFORCE'],
            ['title' => 'Engineering', 'copy' => 'The Light Speed Transmission changes ratios without crossing adjacent gears.', 'stat' => '8,500 RPM'],
            ['title' => 'Interior Study', 'copy' => 'The cabin balances a low seating position with direct, minimal information.', 'stat' => 'SMARTCLUSTER'],
            ['title' => 'Final Form', 'copy' => 'The Jesko is not an evolution of convention. It is a challenge to it.', 'stat' => 'KOENIGSEGG JESKO'],
        ],

        // 09 / The brief
        'brief_title' => 'Named for a',
        'brief_title_emphasis' => 'legacy.',
        'brief_lead' => 'Christian von Koenigsegg named the car for his father, Jesko—a direct acknowledgment of the conviction behind the company’s earliest years.',
        'brief_body' => 'Its architecture brings together a compact flat-plane-crank V8, a multi-clutch transmission capable of near-instant ratio selection, and an aerodynamic package designed for exceptional downforce.',

        // 10 / Technical record
        'specifications' => [
            ['label' => 'Engine', 'value' => '5.0-litre twin-turbo V8'],
            ['label' => 'Output', 'value' => '1,600 hp on E85'],
            ['label' => 'Transmission', 'value' => '9-speed Light Speed Transmission'],
            ['label' => 'Redline', 'value' => '8,500 rpm'],
            ['label' => 'Dry weight', 'value' => '1,320 kg'],
            ['label' => 'Downforce', 'value' => 'Up to 1,400 kg'],
        ],

        // Related / Koenigsegg
        'related' => [
            ['slug' => 'koenigsegg-regera', 'text' => 'A direct-drive hybrid grand tourer that rejected the conventional gearbox.'],
            ['slug' => 'koenigsegg-gemera', 'text' => 'A four-seat megacar that reconsiders performance, packaging and usability.'],
        ],
        'return_link_text' => 'Return to luxury collection',
    ],
];
