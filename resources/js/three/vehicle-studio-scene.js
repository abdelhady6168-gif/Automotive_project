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
 *   4. render the scene to the canvas
 */
import * as THREE from 'three';
import { createStudioCanvas } from './studio-canvas';
import { createStudioRoom } from './studio-room';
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

    let disposed = false;
    if (settings.modelAvailable) {
        loadModel(settings.modelUrl)
            .then((loaded) => {
                if (disposed) return disposeObject(loaded); // the studio was closed meanwhile
                room.frame.add(placeModel(loaded, framing, renderer));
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

    let firstFrame = true;
    canvas.start((delta) => {
        const progress = getProgress();

        moveCamera(progress, delta);
        floor.update(renderer, scene, camera);
        contactShadows.update(renderer, scene);
        room.update(progress, delta);
        renderer.render(scene, camera);

        if (firstFrame) {
            firstFrame = false;
            onFirstFrame();
        }
    });

    function dispose() {
        if (disposed) return;
        disposed = true;
        disposeObject(scene); // studio and vehicle meshes
        floor.dispose();
        contactShadows.dispose();
        canvas.dispose();
    }

    return { dispose };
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
