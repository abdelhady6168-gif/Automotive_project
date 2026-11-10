<?php

/*
|--------------------------------------------------------------------------
| Site atmosphere photography
|--------------------------------------------------------------------------
|
| The six environmental photographs used as backgrounds across the site
| (hero, category headers, closing section). They are fixed design assets,
| not vehicle content, so they live here rather than in the database.
| The footer's "Image credits" panel reads from this list.
|
| Source: concept src/data/assets.ts. Paths are relative to /public.
|
*/

return [
    'credits' => [
        [
            'path' => 'images/backgrounds/porsche-dark.jpg',
            'creator' => 'Lustre Studio',
            'source_name' => 'Unsplash',
            'source_url' => 'https://unsplash.com/photos/1713359968165-5276b614bc2d',
            'license' => 'Unsplash License',
            'subject' => 'Porsche studio atmosphere; exact variant not asserted',
        ],
        [
            'path' => 'images/backgrounds/porsche-track.jpg',
            'creator' => 'Maurice Sahl',
            'source_name' => 'Unsplash',
            'source_url' => 'https://unsplash.com/photos/1686426767098-9bae2879a14a',
            'license' => 'Unsplash License',
            'subject' => 'Porsche motorsport atmosphere; exact variant not asserted',
        ],
        [
            'path' => 'images/categories/luxury-studio.jpg',
            'creator' => 'Tuna Ekici',
            'source_name' => 'Unsplash',
            'source_url' => 'https://unsplash.com/photos/1645400379459-f6fd3d963fd4',
            'license' => 'Unsplash License',
            'subject' => 'Luxury automotive studio atmosphere',
        ],
        [
            'path' => 'images/categories/track-night.jpg',
            'creator' => 'Felix Berger',
            'source_name' => 'Unsplash',
            'source_url' => 'https://unsplash.com/photos/1572359642202-3cc832e60700',
            'license' => 'Unsplash License',
            'subject' => 'Night circuit atmosphere',
        ],
        [
            'path' => 'images/categories/desert.jpg',
            'creator' => 'Bea Vallejo',
            'source_name' => 'Unsplash',
            'source_url' => 'https://unsplash.com/photos/1764786079771-42e0be2fc365',
            'license' => 'Unsplash License',
            'subject' => 'Desert environment atmosphere',
        ],
        [
            'path' => 'images/backgrounds/detail.jpg',
            'creator' => 'zero take',
            'source_name' => 'Unsplash',
            'source_url' => 'https://unsplash.com/photos/1618642542397-ef97a739f1d7',
            'license' => 'Unsplash License',
            'subject' => 'Automotive material detail',
        ],
    ],
];
