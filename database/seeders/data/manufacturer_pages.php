<?php

// Source: concept src/pages/PorschePage.tsx (texts, photographs and alt texts).
// One entry per manufacturer that has a page, keyed by the manufacturer's slug.
// Image paths are relative to /public. "return_category" is a category slug;
// ManufacturerPageSeeder turns it into return_category_id.

return [
    'porsche' => [
        // 1. Hero
        'hero_image_path' => 'images/backgrounds/porsche-track.jpg',
        'hero_image_alt' => 'Porsche driving on a race circuit at night',
        'tagline' => 'One idea, refined relentlessly: make every input immediate and every gram accountable.',

        // 2. Origin
        'origin_title' => 'Engineering as',
        'origin_title_emphasis' => 'identity.',
        'origin_lead' => 'Porsche was conceived first as an engineering office, not an image. That origin still defines the marque.',
        'origin_body' => 'From the compact 356 to the enduring rear-engine 911 and the high-voltage Taycan, each generation asks the same question: how can performance become more precise, more repeatable and more human?',

        // 3. Timeline
        'timeline_eyebrow' => 'Six moments',
        'timeline_title' => 'An unbroken',
        'timeline_title_emphasis' => 'line.',

        // 4. Philosophy ("\n" is the line break in the large titles)
        'design_title' => "Evolution,\nnot fashion.",
        'design_text' => 'Porsche design is a discipline of continuity. Proportion, surface and identity evolve only when a functional reason makes change inevitable.',
        'engineering_title' => "Response,\nrepeated.",
        'engineering_text' => 'Performance is meaningful when it remains available: lap after lap, stop after stop, input after input.',
        'gallery_image_path' => 'images/backgrounds/porsche-dark.jpg',
        'gallery_image_alt' => 'Porsche in a dark studio',
        'detail_image_path' => 'images/backgrounds/detail.jpg',
        'detail_image_alt' => 'Automotive lighting and material detail',

        // 5. Collection
        'collection_title' => 'Three forms of',
        'collection_title_emphasis' => 'performance.',
        'return_category' => 'luxury',
        'return_link_text' => 'Return to luxury collection',
    ],
];
