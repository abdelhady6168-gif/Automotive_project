<?php

/*
|--------------------------------------------------------------------------
| Vehicle 3D studio and model management
|--------------------------------------------------------------------------
|
| Since Stage 7D the per-vehicle settings live in the database and are
| edited in the Admin Panel (3D models):
|   vehicle_3d_settings   framing (preset + overrides) and the published model
|   vehicle_models        every registered, uploaded or optimised GLB file
|   model_optimizations   the optimisation history
| App\Services\Vehicle3DService is still the only code the public pages use
| to read 3D settings.
|
| This file keeps what is not per-vehicle data:
|
| presets      Camera framing per body type, copied from the concept
|              (src/data/vehicle3D.ts). A vehicle uses one preset; any value
|              can be overridden per vehicle in the Admin Panel.
|              scale            uniform model scale
|              position         [x, y, z] in metres; y = 0.2 stands the car on the plinth
|              rotation         [x, y, z] in degrees
|              camera_distance  how far the camera orbits from the centre
|              camera_height    camera height at the first scene
|              target_height    height of the point the camera looks at
|              field_of_view    vertical field of view in degrees
|
| experiences  FALLBACK model of a dedicated experience (the Jesko), used only
|              until a model for that vehicle is published in the Admin Panel.
|              Its camera path, lighting and material settings are authored in
|              resources/js/three/jesko-experience.js.
|
| calibration  Targets for the Admin Panel's "Check size" suggestions (see
|              below). The public pages never use them.
|
| models       Model management settings (see below).
|
*/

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

    // Used for a vehicle that has no framing row yet (e.g. a new vehicle).
    'default_preset' => 'coupe',

    'experiences' => [
        // The optimised Jesko Attack model (never modified by the application).
        // Fallback until a Jesko model is published through the Admin Panel.
        'koenigsegg-jesko' => [
            'model' => 'models/jesko/koenigsegg-jesko-attack.glb',
            'enabled' => true,
        ],
    ],

    // "Check size" in the Admin Panel (App\Services\Models\CalibrationAdvisor):
    // suggestions only. Changing these changes no saved framing and no page.
    'calibration' => [
        // How long a vehicle of each preset should appear, in studio units: an
        // editorial, visual target, NOT a real-world vehicle specification.
        'display_lengths' => ['coupe' => 4.7, 'low_car' => 4.5, 'sedan' => 4.8, 'suv' => 5.0, 'pickup' => 5.6],

        // A current length this close to the target is called "optional" to change.
        'tolerance' => 0.10,

        // Width and height as a share of the length, from … to …: outside
        // these, the file probably contains more than a vehicle.
        'proportions' => ['width' => [0.3, 0.6], 'height' => [0.2, 0.5]],

        // Top of the plinth (PLINTH_TOP in resources/js/three/studio-room.js).
        // Only suggested with a scale; the presets keep their own position.
        'plinth_top' => 0.21,

        // The camera path should stay at least this far from the model's box.
        'camera_clearance' => 0.5,

        // Longest measurement during a page request, in seconds.
        'timeout' => 30,
    ],

    'models' => [
        // "Register existing model" offers the .glb files inside this folder
        // (and its subfolders). Registered files are used where they are and
        // are never copied, moved, changed or deleted by the application.
        'registered_root' => env('MODEL_REGISTERED_ROOT', public_path('models')),

        // Uploaded originals and optimised copies (public/uploads/models/…,
        // excluded from Git) are stored on the "uploads" disk.
        'upload_folder' => 'models',

        // Upload limit in MB. The form uses the smaller of this value and
        // PHP's own limits (upload_max_filesize, post_max_size). Larger files
        // are copied into public/models and registered instead.
        'upload_max_mb' => (int) env('MODEL_UPLOAD_MAX_MB', 40),

        // Automatic optimisation: an original LARGER than this is optimised
        // automatically with the default profile after validation (vehicles
        // with a dedicated experience excepted). Compared in bytes;
        // 1 MB = 1,048,576 bytes. Change it in .env without editing code.
        'optimization_threshold_mb' => (float) env('MODEL_OPTIMIZATION_THRESHOLD_MB', 60),
        'default_profile' => env('MODEL_DEFAULT_PROFILE', 'balanced'),

        // How Laravel runs the glTF scripts in scripts/gltf (Node.js).
        'node_binary' => env('NODE_BINARY', 'node'),
        'validation_timeout' => 300,   // seconds
        'optimization_timeout' => 1800, // seconds (the queue worker's --timeout should match)

        // Extensions the public Three.js loader can display. A model that
        // REQUIRES anything else is rejected (e.g. KHR_texture_basisu needs a
        // KTX2 decoder the site does not include).
        'supported_extensions' => [
            'KHR_materials_clearcoat', 'KHR_materials_ior', 'KHR_materials_specular', 'KHR_materials_transmission',
            'KHR_materials_volume', 'KHR_materials_sheen', 'KHR_materials_iridescence', 'KHR_materials_anisotropy',
            'KHR_materials_emissive_strength', 'KHR_materials_dispersion', 'KHR_materials_unlit', 'EXT_materials_bump',
            'KHR_texture_transform', 'KHR_mesh_quantization', 'KHR_lights_punctual',
            'EXT_texture_webp', 'EXT_texture_avif', 'EXT_mesh_gpu_instancing',
            'EXT_meshopt_compression',    // decoded by meshoptimizer's MeshoptDecoder (bundled by Vite)
            'KHR_draco_mesh_compression', // decoded by public/vendor/draco (from the three package)
        ],
    ],

    // Optimisation profiles. The Admin Panel form starts from a profile and
    // every value can then be changed.
    //   texture      largest texture side in pixels (only larger textures are downscaled)
    //   geometry     percentage of triangles kept (100 = no simplification)
    //   compression  none | meshopt | draco
    'profiles' => [
        'performance' => ['label' => 'Performance', 'texture' => 1024, 'geometry' => 50, 'compression' => 'meshopt'],
        'balanced' => ['label' => 'Balanced', 'texture' => 2048, 'geometry' => 75, 'compression' => 'meshopt'],
        'high_quality' => ['label' => 'High Quality', 'texture' => 4096, 'geometry' => 100, 'compression' => 'meshopt'],
    ],
];
