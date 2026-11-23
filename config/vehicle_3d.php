<?php

/*
|--------------------------------------------------------------------------
| Vehicle 3D studio
|--------------------------------------------------------------------------
|
| Settings for the eight-scene 3D studio on each vehicle page (concept:
| src/data/vehicle3D.ts). Read only by App\Services\Vehicle3DService, so
| these settings can later move to the database (Admin Panel stage) by
| changing that one class.
|
| presets   Camera framing per body type, copied from the concept.
|           scale            uniform model scale
|           position         [x, y, z] in metres; y = 0.2 stands the car on the plinth
|           rotation         [x, y, z] in degrees (the concept uses radians;
|                            degrees are easier to edit)
|           camera_distance  how far the camera orbits from the centre
|           camera_height    camera height at the first scene
|           target_height    height of the point the camera looks at
|           field_of_view    vertical field of view in degrees
|
| vehicles  One entry per vehicle slug (every vehicle except the Jesko, whose
|           dedicated experience is configured separately).
|           preset   one of the presets above
|           model    the GLB/GLTF file, relative to /public
|           enabled  load the model? Keep false until the real, verified
|                    model file is in place. Never point an entry at a
|                    different car as a substitute.
|           Any preset value can be overridden per vehicle, e.g.
|           'scale' => 1.02, 'rotation' => [0, 180, 0], 'camera_distance' => 9.
|
| To activate a model: copy it to public/models/vehicles/{slug}.glb, set
| 'enabled' => true and adjust scale, rotation and camera values if needed.
| A model is only loaded when it is enabled AND its file exists.
|
| experiences  Dedicated 3D experiences (the Jesko). Their camera path,
|              lighting and material settings are authored in their own
|              script (resources/js/three/jesko-experience.js); only the
|              model file is configured here. The page's texts are in the
|              vehicle_experiences table.
|
*/

$vehicle = fn (string $slug, string $preset): array => [
    'preset' => $preset,
    'model' => "models/vehicles/{$slug}.glb",
    'enabled' => false,
];

$coupe = [
    'scale' => 1,
    'position' => [0, 0.2, 0],
    'rotation' => [0, 0, 0],
    'camera_distance' => 8.8,
    'camera_height' => 2.1,
    'target_height' => 0.65,
    'field_of_view' => 42,
];

return [
    'presets' => [
        'coupe' => $coupe,
        'low_car' => [...$coupe, 'camera_distance' => 8.4, 'camera_height' => 1.9, 'target_height' => 0.55],
        'sedan' => [...$coupe, 'camera_distance' => 9.3, 'camera_height' => 2.2, 'target_height' => 0.72],
        'suv' => [...$coupe, 'camera_distance' => 10, 'camera_height' => 2.6, 'target_height' => 0.95, 'field_of_view' => 44],
        'pickup' => [...$coupe, 'camera_distance' => 11.5, 'camera_height' => 2.8, 'target_height' => 1, 'field_of_view' => 45],
    ],

    'vehicles' => [
        'aston-martin-db12' => $vehicle('aston-martin-db12', 'coupe'),
        'aston-martin-vantage' => $vehicle('aston-martin-vantage', 'low_car'),
        'aston-martin-dbs-superleggera' => $vehicle('aston-martin-dbs-superleggera', 'coupe'),
        'porsche-911-carrera' => $vehicle('porsche-911-carrera', 'low_car'),
        'porsche-911-gt3-rs' => $vehicle('porsche-911-gt3-rs', 'low_car'),
        'porsche-taycan-turbo-gt' => $vehicle('porsche-taycan-turbo-gt', 'sedan'),
        'bentley-continental-gt' => $vehicle('bentley-continental-gt', 'coupe'),
        'bentley-flying-spur' => $vehicle('bentley-flying-spur', 'sedan'),
        'bentley-bentayga' => $vehicle('bentley-bentayga', 'suv'),
        'range-rover' => $vehicle('range-rover', 'suv'),
        'range-rover-sport' => $vehicle('range-rover-sport', 'suv'),
        'range-rover-velar' => $vehicle('range-rover-velar', 'suv'),
        'koenigsegg-regera' => $vehicle('koenigsegg-regera', 'low_car'),
        'koenigsegg-gemera' => $vehicle('koenigsegg-gemera', 'low_car'),
        'dodge-challenger-srt-hellcat' => $vehicle('dodge-challenger-srt-hellcat', 'coupe'),
        'dodge-charger-daytona' => $vehicle('dodge-charger-daytona', 'sedan'),
        'dodge-viper-acr' => $vehicle('dodge-viper-acr', 'low_car'),
        'bmw-m3-competition' => $vehicle('bmw-m3-competition', 'sedan'),
        'bmw-m4-csl' => $vehicle('bmw-m4-csl', 'coupe'),
        'bmw-m5' => $vehicle('bmw-m5', 'sedan'),
        'chevrolet-corvette-z06' => $vehicle('chevrolet-corvette-z06', 'low_car'),
        'chevrolet-corvette-zr1' => $vehicle('chevrolet-corvette-zr1', 'low_car'),
        'chevrolet-camaro-zl1' => $vehicle('chevrolet-camaro-zl1', 'coupe'),
        'ford-mustang-gt' => $vehicle('ford-mustang-gt', 'coupe'),
        'ford-mustang-dark-horse' => $vehicle('ford-mustang-dark-horse', 'coupe'),
        'ford-mustang-shelby-gt500' => $vehicle('ford-mustang-shelby-gt500', 'coupe'),
        'ford-f150-raptor' => $vehicle('ford-f150-raptor', 'pickup'),
        'ford-f150-raptor-r' => $vehicle('ford-f150-raptor-r', 'pickup'),
        'ford-ranger-raptor' => $vehicle('ford-ranger-raptor', 'pickup'),
        'toyota-tundra-trd-pro' => $vehicle('toyota-tundra-trd-pro', 'pickup'),
        'toyota-tacoma-trd-pro' => $vehicle('toyota-tacoma-trd-pro', 'pickup'),
        'toyota-hilux-gr-sport' => $vehicle('toyota-hilux-gr-sport', 'pickup'),
    ],

    'experiences' => [
        // The optimised Jesko Attack model (never modified by the application).
        'koenigsegg-jesko' => [
            'model' => 'models/jesko/koenigsegg-jesko-attack.glb',
            'enabled' => true,
        ],
    ],
];
