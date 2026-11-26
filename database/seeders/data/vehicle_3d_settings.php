<?php

// The framing preset of each vehicle's shared 3D studio, copied exactly from
// config/vehicle_3d.php as it was before Stage 7D (concept: src/data/vehicle3D.ts).
// Used by the 2026_11_25 migration (existing databases) and by
// Vehicle3DSettingsSeeder (fresh installs and tests). No vehicle had overrides
// or an enabled model, so only the preset is needed; everything else starts empty.
// The Jesko is not listed: it has its own dedicated experience.

return [
    'aston-martin-db12' => 'coupe',
    'aston-martin-vantage' => 'low_car',
    'aston-martin-dbs-superleggera' => 'coupe',
    'porsche-911-carrera' => 'low_car',
    'porsche-911-gt3-rs' => 'low_car',
    'porsche-taycan-turbo-gt' => 'sedan',
    'bentley-continental-gt' => 'coupe',
    'bentley-flying-spur' => 'sedan',
    'bentley-bentayga' => 'suv',
    'range-rover' => 'suv',
    'range-rover-sport' => 'suv',
    'range-rover-velar' => 'suv',
    'koenigsegg-regera' => 'low_car',
    'koenigsegg-gemera' => 'low_car',
    'dodge-challenger-srt-hellcat' => 'coupe',
    'dodge-charger-daytona' => 'sedan',
    'dodge-viper-acr' => 'low_car',
    'bmw-m3-competition' => 'sedan',
    'bmw-m4-csl' => 'coupe',
    'bmw-m5' => 'sedan',
    'chevrolet-corvette-z06' => 'low_car',
    'chevrolet-corvette-zr1' => 'low_car',
    'chevrolet-camaro-zl1' => 'coupe',
    'ford-mustang-gt' => 'coupe',
    'ford-mustang-dark-horse' => 'coupe',
    'ford-mustang-shelby-gt500' => 'coupe',
    'ford-f150-raptor' => 'pickup',
    'ford-f150-raptor-r' => 'pickup',
    'ford-ranger-raptor' => 'pickup',
    'toyota-tundra-trd-pro' => 'pickup',
    'toyota-tacoma-trd-pro' => 'pickup',
    'toyota-hilux-gr-sport' => 'pickup',
];
