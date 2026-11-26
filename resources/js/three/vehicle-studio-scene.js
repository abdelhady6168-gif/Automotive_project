/**
 * The Three.js scene of the eight-scene vehicle studio (concept: Canvas,
 * CameraRig and Studio in src/components/three/Vehicle3DExperience.tsx).
 *
 * Loaded on demand by resources/js/site/vehicle-studio.js, so pages without
 * a studio never download Three.js.
 *
 * Every animation frame, in the same order as the concept:
 *   1. move the camera along its eight-point path (scroll progress)
 *   2. render the floor reflection and the contact shadows
 *   3. turn the studio frame, update the scroll-dependent lights
 *   4. fade a side wall the camera is outside of (only when a model is shown)
 *   5. set the vehicle's reflection strength (only when a model is shown)
 *   6. render the scene to the canvas
 */
import * as THREE from 'three';
import { createStudioCanvas } from './studio-canvas';
import { createStudioRoom, WALL_X } from './studio-room';
import { createLightPanelEnvironment } from './studio-environment';

/**
 * Reflections for the vehicle (the Jesko experience's approach, see
 * jesko-experience.js): glowing light panels photographed into an
 * environment map. Glossy, metallic car materials get their colour mostly
 * from what they reflect; without this they look almost black in the dark
 * studio. Same panels and the same strength as the Jesko: 0.42, rising to
 * 0.50 over the scroll. Applied to the VEHICLE's materials only; the room,
 * plinth, walls and floor are lit exactly as before.
 */
const LIGHT_PANELS = [ // copied from jesko-experience.js (lightPanels)
    { color: '#f1f1ed', intensity: 2.4, position: [0, 7, 0], scale: [12, 5] },
    { color: '#f1f1ed', intensity: 1.2, position: [7, 3, 5], scale: [8, 1.4] },
    { color: '#f1f1ed', intensity: 0.8, position: [-7, 2.5, 3], scale: [8, 1] },
    { color: '#a31c1b', intensity: 1.1, position: [-5, 2, -6], scale: [6, 2] },
];
const REFLECTION_INTENSITY_START = 0.42;
const REFLECTION_INTENSITY_RISE = 0.08; // reaches 0.50 at the end of the scroll

/**
 * How visible a side wall stays while the camera is outside it (the same
 * value as the Jesko experience). See fadeWalls() below.
 */
const WALL_FADE_OPACITY = 0.08;
import { createReflectorFloor } from './reflector-floor';
import { createContactShadows } from './contact-shadows';
import { loadModel, prepareModel, centreOnGround, disposeObject } from './model-loader';

/**
 * The eight camera positions, one per scene, scaled by the vehicle's framing
 * (concept: createCameraPoints). They circle the car: front three-quarter,
 * front, other side, side profile, rear, low rear, cabin height, final view.
 */
function createCameraPoints({ cameraDistance: d, cameraHeight: h }) {
    return [
        new THREE.Vector3(d * 0.65, h, d * 0.85),
        new THREE.Vector3(d * 0.28, h * 0.62, d * 0.68),
        new THREE.Vector3(-d * 0.34, h * 0.78, d * 0.68),
        new THREE.Vector3(-d * 0.82, h * 0.92, 0),
        new THREE.Vector3(-d * 0.48, h * 0.7, -d * 0.7),
        new THREE.Vector3(d * 0.24, h * 0.55, -d * 0.48),
        new THREE.Vector3(d * 0.5, h * 0.82, d * 0.12),
        new THREE.Vector3(d * 0.72, h * 1.28, d * 0.88),
    ];
}

/**
 * Builds the studio inside `container` and starts rendering.
 *
 * settings:     the studio data from Vehicle3DService (framing, model URL…)
 * getProgress:  returns the current scroll progress through the section (0–1)
 * onFirstFrame: called once the first image is on screen
 *
 * Throws when WebGL is not available. Returns { dispose }.
 */
export function createVehicleStudioScene({ container, settings, getProgress, onFirstFrame = () => {} }) {
    const { framing } = settings;

    const points = createCameraPoints(framing);
    const camera = new THREE.PerspectiveCamera(framing.fieldOfView, 1, 0.1, 60);
    camera.position.copy(points[0]);
    camera.lookAt(0, 0, 0);

    const canvas = createStudioCanvas(container, camera, { onContextLost: () => dispose() });
    const { renderer } = canvas;

    // Scene contents, added in the same order as the concept.
    const scene = new THREE.Scene();
    const room = createStudioRoom(scene);
    const floor = createReflectorFloor();
    scene.add(floor.mesh);
    const contactShadows = createContactShadows({ position: [0, 0.01, 0], opacity: 0.45, scale: 8, blur: 2.5, far: 4 });
    scene.add(contactShadows.group);

    // The vehicle's saved brightness (Admin Panel → Public studio lighting);
    // 1 = the default, i.e. exactly 0.42 rising to 0.50.
    const brightness = settings.reflectionBrightness ?? 1;
    const reflectionIntensity = (progress) => (REFLECTION_INTENSITY_START + progress * REFLECTION_INTENSITY_RISE) * brightness;

    let disposed = false;
    let modelShown = false;
    let reflections = null; // the vehicle's environment map, once a model is shown
    if (settings.modelAvailable) {
        loadModel(settings.modelUrl)
            .then((loaded) => {
                if (disposed) return disposeObject(loaded); // the studio was closed meanwhile
                const vehicle = placeModel(loaded, framing, renderer);
                reflections = createVehicleReflections(renderer, vehicle);
                reflections.setIntensity(reflectionIntensity(getProgress()));
                room.frame.add(vehicle);
                modelShown = true; // from now on a wall that hides the car may fade (fadeWalls)
            })
            .catch((error) => console.error(`The 3D model ${settings.modelPath} could not be loaded.`, error));
    }

    // Camera rig state (concept: CameraRig). The camera eases towards its
    // target instead of jumping, which makes the movement smooth.
    const currentPosition = points[0].clone();
    const look = new THREE.Vector3(0, framing.targetHeight, 0);
    const target = new THREE.Vector3();
    const lookGoal = new THREE.Vector3();

    function moveCamera(progress, delta) {
        // Which two points the camera is between, and how far (eased with smoothstep).
        const scaled = progress * (points.length - 1);
        const index = Math.min(points.length - 2, Math.floor(scaled));
        const local = THREE.MathUtils.smoothstep(scaled - index, 0, 1);
        target.lerpVectors(points[index], points[index + 1], local);

        currentPosition.lerp(target, 1 - Math.exp(-delta * 4));
        camera.position.copy(currentPosition);

        // The look-at point rises a little in the middle of the sequence.
        lookGoal.set(0, framing.targetHeight + Math.sin(progress * Math.PI) * 0.16, 0);
        look.lerp(lookGoal, 1 - Math.exp(-delta * 5));
        camera.lookAt(look);
    }

    /**
     * Side-wall fading (the approach of fadeWalls() in jesko-experience.js:
     * same target opacity and fading speed).
     *
     * In two scenes (Side profile and Interior study) the camera path passes
     * outside a side wall, which then stands between the camera and the car.
     * A wall fades to WALL_FADE_OPACITY only while it really blocks the view,
     * i.e. the line from the camera to the point it looks at passes through
     * the wall panel, and fades back in afterwards. (Unlike the Jesko, merely
     * being beyond the wall's plane is not enough: in scenes 1, 5 and 8 the
     * camera looks past the wall's end, and those scenes must not change.)
     * A wall that is not fading is a normal opaque wall, exactly as before.
     * Only used once a real model is shown: reserved studios keep their walls
     * exactly as in the concept.
     */
    const WALL_HALF_LENGTH = 3.4; // the wall box is 6.8 long (z) …
    const WALL_HEIGHT = 5.2;      // … and 5.2 high, standing on the floor (studio-room.js)
    const cameraLocal = new THREE.Vector3();
    const lookLocal = new THREE.Vector3();

    function wallBlocksView(side) {
        const wallX = side * WALL_X;
        // Camera on the outside, look point on the inside of this wall?
        if (cameraLocal.x * side <= WALL_X - 0.05 || lookLocal.x * side >= WALL_X) return false;
        const t = (wallX - cameraLocal.x) / (lookLocal.x - cameraLocal.x); // where the line crosses the wall's plane
        const z = cameraLocal.z + (lookLocal.z - cameraLocal.z) * t;
        const y = cameraLocal.y + (lookLocal.y - cameraLocal.y) * t;
        return Math.abs(z) <= WALL_HALF_LENGTH && y >= 0 && y <= WALL_HEIGHT;
    }

    function fadeWalls(delta) {
        room.frame.updateMatrixWorld();
        // The frame turns, so compare in its own space.
        room.frame.worldToLocal(cameraLocal.copy(camera.position));
        room.frame.worldToLocal(lookLocal.copy(look));
        [-1, 1].forEach((side, i) => {
            const material = room.wallMaterials[i];
            const goal = wallBlocksView(side) ? WALL_FADE_OPACITY : 1;
            material.opacity += (goal - material.opacity) * Math.min(1, delta * 6);
            if (material.opacity > 0.999) material.opacity = 1; // fully back: an ordinary opaque wall again
            material.depthWrite = material.opacity > 0.95;
            const transparent = material.opacity < 1;
            if (material.transparent !== transparent) {
                material.transparent = transparent;
                material.needsUpdate = true;
            }
        });
    }

    let firstFrame = true;
    canvas.start((delta) => {
        const progress = getProgress();

        moveCamera(progress, delta);
        floor.update(renderer, scene, camera);
        contactShadows.update(renderer, scene);
        room.update(progress, delta);
        if (modelShown) fadeWalls(delta);
        reflections?.setIntensity(reflectionIntensity(progress));
        renderer.render(scene, camera);

        if (firstFrame) {
            firstFrame = false;
            onFirstFrame();
        }
    });

    function dispose() {
        if (disposed) return;
        disposed = true;
        reflections?.dispose(); // the environment map and its light panels
        reflections = null;
        disposeObject(scene); // studio and vehicle meshes
        floor.dispose();
        contactShadows.dispose();
        canvas.dispose();
    }

    return { dispose };
}

/**
 * Gives the vehicle's materials (and only those) the light-panel reflections.
 * createLightPanelEnvironment() normally sets scene.environment, which every
 * material in the scene would reflect; here it receives a stand-in object
 * instead, and the finished environment map is assigned to the vehicle's
 * materials as their own envMap. Returns { setIntensity(value), dispose() }.
 */
function createVehicleReflections(renderer, vehicle) {
    const holder = {}; // receives .environment from createLightPanelEnvironment()
    const environment = createLightPanelEnvironment(renderer, holder, LIGHT_PANELS);

    const materials = new Set();
    vehicle.traverse((object) => {
        if (!object.isMesh) return;
        for (const material of Array.isArray(object.material) ? object.material : [object.material]) {
            if (material?.isMeshStandardMaterial) materials.add(material); // also MeshPhysicalMaterial
        }
    });
    for (const material of materials) {
        material.envMap = holder.environment;
        material.needsUpdate = true;
    }

    return {
        setIntensity(value) {
            for (const material of materials) material.envMapIntensity = value;
        },
        dispose() {
            for (const material of materials) material.envMap = null;
            environment.dispose(); // frees the cube map and the light panels
        },
    };
}

/**
 * Puts a loaded model on the plinth with the vehicle's configured scale,
 * rotation (degrees) and position (concept: ConfiguredVehicle).
 */
function placeModel(loaded, framing, renderer) {
    prepareModel(loaded, renderer);
    const holder = new THREE.Group();
    holder.add(centreOnGround(loaded));
    holder.scale.setScalar(framing.scale);
    holder.position.fromArray(framing.position);
    holder.rotation.set(...framing.rotation.map((degrees) => THREE.MathUtils.degToRad(degrees)));
    return holder;
}
