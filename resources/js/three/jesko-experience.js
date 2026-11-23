/**
 * The Jesko's dedicated 3D experience (concept: src/components/three/
 * JeskoExperience.tsx). A direct port of that component: same camera path,
 * lighting, reflections, shadows and material corrections.
 *
 * Compared with the shared vehicle studio it adds:
 *  - studio reflections from light panels (studio-environment.js),
 *  - a camera rig that keeps the whole car in frame and clear of the caption,
 *  - side walls that fade out while the camera is behind them,
 *  - corrected finishes for materials the model file leaves blank,
 *  - a second, sharper contact shadow on the plinth, under the car.
 *
 * The model file (public/models/jesko/koenigsegg-jesko-attack.glb) is only
 * read, never changed.
 *
 * Every animation frame, in the same order as the concept:
 *   1. move the camera (and fog) for the current scroll progress
 *   2. render the floor reflection and the floor's contact shadows
 *   3. turn the studio frame, fade the walls, update the lights
 *   4. the plinth shadow (drawn once, after the model has loaded)
 *   5. render the scene to the canvas
 */
import * as THREE from 'three';
import { createStudioCanvas } from './studio-canvas';
import { createStudioRoom, FRAME_TURN, WALL_X, PLINTH_TOP } from './studio-room';
import { createLightPanelEnvironment } from './studio-environment';
import { createReflectorFloor } from './reflector-floor';
import { createContactShadows } from './contact-shadows';
import { loadModel, disposeObject } from './model-loader';

/**
 * Measured half extents of the Jesko Attack model at scale 1 (metres, nose
 * towards +Z, mirrors included). The model is centred and stood on the
 * plinth after loading, so these stay valid; the camera rig uses them to
 * keep the car in frame.
 */
const VEHICLE_HALF = new THREE.Vector3(1.12, 0.61, 2.33);
const VEHICLE_CENTER_Y = PLINTH_TOP + VEHICLE_HALF.y;
const FOG_NEAR = 8;
const FOG_FAR = 24;

/** The eight authored camera positions, one per scene. */
const cameraPoints = [
    new THREE.Vector3(6, 2.2, 8),
    new THREE.Vector3(2.5, 1.3, 6),
    new THREE.Vector3(-3, 1.7, 6),
    new THREE.Vector3(-7, 2, 0),
    new THREE.Vector3(-4, 1.5, -6),
    new THREE.Vector3(2, 1.1, -4),
    new THREE.Vector3(4, 1.8, 1),
    new THREE.Vector3(7, 2.8, 8),
];

/** The eight corners of the car's bounding box (around its centre). */
const vehicleCorners = [-1, 1].flatMap((x) => [-1, 1].flatMap((y) => [-1, 1].map((z) => (
    new THREE.Vector3(x * VEHICLE_HALF.x, y * VEHICLE_HALF.y, z * VEHICLE_HALF.z)
))));

const worldUp = new THREE.Vector3(0, 1, 0);

/** The light panels that the paint, glass and metal reflect. */
const lightPanels = [
    { color: '#f1f1ed', intensity: 2.4, position: [0, 7, 0], scale: [12, 5] },
    { color: '#f1f1ed', intensity: 1.2, position: [7, 3, 5], scale: [8, 1.4] },
    { color: '#f1f1ed', intensity: 0.8, position: [-7, 2.5, 3], scale: [8, 1] },
    { color: '#a31c1b', intensity: 1.1, position: [-5, 2, -6], scale: [6, 2] },
];

/**
 * Several materials in the model (exported from Unreal) carry no PBR values,
 * which glTF reads as rough white metal. They get plausible studio finishes,
 * matched by material name. The file itself is not changed.
 */
const materialPresets = [
    [/^MI_Glass_Light/, { color: '#ffffff', metalness: 0, roughness: 0.04, opacity: 0.18 }],
    [/^MI_Light/, { color: '#d8d8d8', metalness: 1, roughness: 0.12 }],
    [/^MI_Mirror/, { color: '#e6e6e6', metalness: 1, roughness: 0.03 }],
    [/^MI_Logo/, { color: '#d0d0d0', metalness: 1, roughness: 0.2 }],
    [/^MI_Exhaust/, { color: '#6f6a66', metalness: 1, roughness: 0.32 }],
    [/^MI_(Engine|Grid)/, { color: '#1f1f1f', metalness: 0.55, roughness: 0.5 }],
    [/Carbon/, { color: '#121212', metalness: 0.2, roughness: 0.38 }],
    [/^MI_Cabin/, { color: '#161616', metalness: 0.05, roughness: 0.62 }],
];

/**
 * The screen region (normalised device coordinates, -1..1) the car should
 * stay inside: left of the caption column on wide screens, between the
 * header and the caption on portrait screens.
 */
function safeRegion(width, height) {
    if (height > width) return { left: -0.92, right: 0.92, bottom: -0.15, top: 0.8 };
    if (width >= 768) return { left: -0.9, right: 0.28, bottom: -0.8, top: 0.72 };
    return { left: -0.92, right: 0.92, bottom: -0.85, top: 0.8 };
}

/** Shadows, sharp textures and the material corrections above. */
function prepareVehicle(model, anisotropy) {
    const textureSlots = ['map', 'normalMap', 'roughnessMap', 'metalnessMap', 'aoMap', 'emissiveMap'];
    model.traverse((object) => {
        if (!object.isMesh) return;
        object.castShadow = true;
        object.receiveShadow = true;
        const materials = Array.isArray(object.material) ? object.material : [object.material];
        for (const material of materials) {
            if (!(material instanceof THREE.MeshStandardMaterial)) continue;
            for (const slot of textureSlots) {
                if (material[slot]) material[slot].anisotropy = anisotropy;
            }
            const unset = !material.map && material.metalness === 1 && material.roughness === 1;
            const preset = unset ? materialPresets.find(([pattern]) => pattern.test(material.name))?.[1] : undefined;
            if (preset) {
                material.color.set(preset.color);
                material.metalness = preset.metalness;
                material.roughness = preset.roughness;
                if (preset.opacity !== undefined) {
                    material.transparent = true;
                    material.opacity = preset.opacity;
                    material.depthWrite = false;
                }
                material.needsUpdate = true;
            }
            if (material.transparent) object.castShadow = false; // glass casts no shadow
        }
    });
}

/**
 * Builds the experience inside `container` and starts rendering.
 *
 * settings:        { modelUrl, modelAvailable } from Vehicle3DService
 * getProgress:     returns the scroll progress through the section (0–1)
 * onLoadProgress:  called with the download progress (0–1)
 * onModelReady:    the car is on the plinth
 * onModelError:    the model could not be loaded (the studio keeps working)
 *
 * Throws when WebGL is not available. Returns { dispose }.
 */
export function createJeskoExperienceScene({
    container, settings, getProgress,
    onLoadProgress = () => {}, onModelReady = () => {}, onModelError = () => {},
}) {
    const camera = new THREE.PerspectiveCamera(42, 1, 0.1, 60);
    camera.position.set(6, 2.2, 8);
    camera.lookAt(0, 0, 0);

    const canvas = createStudioCanvas(container, camera, { onContextLost: () => dispose() });
    const { renderer, size } = canvas;

    // The studio, with the Jesko's own values.
    const scene = new THREE.Scene();
    const environment = createLightPanelEnvironment(renderer, scene, lightPanels);
    const room = createStudioRoom(scene);
    scene.fog.far = FOG_FAR;
    room.keyLight.intensity = 90;
    room.keyLight.shadow.mapSize.set(2048, 2048); // sharper shadows under the car
    room.keyLight.shadow.bias = -0.0002;
    room.keyLight.shadow.normalBias = 0.02;
    for (const material of room.wallMaterials) material.transparent = true; // so they can fade

    const floor = createReflectorFloor();
    scene.add(floor.mesh);
    const floorShadows = createContactShadows({ position: [0, 0.01, 0], opacity: 0.45, scale: 8, blur: 2.5, far: 4 });
    scene.add(floorShadows.group);

    // The model. Its download starts now (the section is about to be seen).
    let disposed = false;
    let plinthShadows = null;
    if (settings.modelAvailable) {
        loadModel(settings.modelUrl, onLoadProgress)
            .then((model) => {
                if (disposed) return disposeObject(model);
                prepareVehicle(model, Math.min(8, renderer.capabilities.getMaxAnisotropy()));

                // Centre the car on X/Z and stand its tyres on the plinth.
                const box = new THREE.Box3().setFromObject(model);
                const centre = box.getCenter(new THREE.Vector3());
                const holder = new THREE.Group();
                holder.position.set(-centre.x, PLINTH_TOP - box.min.y, -centre.z);
                holder.add(model);
                room.frame.add(holder);

                // Grounding shadow on the plinth top. It turns with the car,
                // so drawing it once stays valid for the whole sequence.
                plinthShadows = createContactShadows({
                    position: [0, PLINTH_TOP + 0.005, 0], opacity: 0.6, scale: [5, 6], blur: 2.5, far: 1.6, frames: 1,
                });
                room.frame.add(plinthShadows.group);

                onModelReady();
            })
            .catch((error) => {
                console.error('Jesko model failed to load', error);
                onModelError();
            });
    }

    // ---- Camera rig (concept: CameraRig) ----
    const currentPosition = new THREE.Vector3(6, 2.2, 8);
    const look = new THREE.Vector3(0, 0.6, 0);
    let fogExtra = 0;
    let viewKey = '';
    const target = new THREE.Vector3();
    const lookGoal = new THREE.Vector3();
    const dir = new THREE.Vector3();
    const right = new THREE.Vector3();
    const up = new THREE.Vector3();
    const p = new THREE.Vector3();

    function moveCamera(progress, delta) {
        // Shift the projection so the look target lands in the middle of the
        // safe region; the fit below then only needs that region's half size.
        const region = safeRegion(size.width, size.height);
        const shiftX = -(region.left + region.right) / 4;
        const shiftY = (region.bottom + region.top) / 4;
        const halfX = (region.right - region.left) / 2;
        const halfY = (region.top - region.bottom) / 2;
        const key = `${size.width}x${size.height}:${shiftX}:${shiftY}`;
        if (viewKey !== key) {
            viewKey = key;
            camera.setViewOffset(size.width, size.height, size.width * shiftX, size.height * shiftY, size.width, size.height);
        }

        // The authored eight-stage path.
        const scaled = progress * (cameraPoints.length - 1);
        const index = Math.min(cameraPoints.length - 2, Math.floor(scaled));
        const local = THREE.MathUtils.smoothstep(scaled - index, 0, 1);
        target.lerpVectors(cameraPoints[index], cameraPoints[index + 1], local);
        lookGoal.set(0, 0.55 + Math.sin(progress * Math.PI) * 0.2, 0);

        // Keep the authored direction, but move the camera back along it
        // whenever the car's bounding box would not fit the safe region.
        dir.subVectors(target, lookGoal);
        const authored = dir.length();
        dir.divideScalar(authored);
        right.crossVectors(worldUp, dir).normalize();
        up.crossVectors(dir, right);
        const tanHalfFov = Math.tan(THREE.MathUtils.degToRad(camera.fov / 2));
        const tanV = tanHalfFov * halfY;
        const tanH = tanHalfFov * camera.aspect * halfX;
        const turn = progress * FRAME_TURN;
        let required = 0;
        for (const corner of vehicleCorners) {
            p.copy(corner).applyAxisAngle(worldUp, turn);
            p.y += VEHICLE_CENTER_Y;
            p.sub(lookGoal);
            const along = p.dot(dir);
            required = Math.max(
                required,
                Math.abs(p.dot(right)) / tanH + along,
                Math.abs(p.dot(up)) / tanV + along,
            );
        }
        const distance = Math.max(authored, required);
        target.copy(lookGoal).addScaledVector(dir, distance);

        const ease = 1 - Math.exp(-delta * 4);
        currentPosition.lerp(target, ease);
        camera.position.copy(currentPosition);
        look.lerp(lookGoal, 1 - Math.exp(-delta * 5));
        camera.lookAt(look);

        // Push the fog back by the same amount, so a camera that moved back
        // keeps the same atmosphere instead of washing the car out.
        fogExtra += (distance - authored - fogExtra) * ease;
        scene.fog.near = FOG_NEAR + fogExtra;
        scene.fog.far = FOG_FAR + fogExtra;
    }

    // ---- Wall fading (concept: EmptyStudio) ----
    const cameraLocal = new THREE.Vector3();

    function fadeWalls(delta) {
        // Fade a side wall while the camera is outside it, so it never hides the car.
        room.frame.updateMatrixWorld();
        room.frame.worldToLocal(cameraLocal.copy(camera.position));
        [-1, 1].forEach((side, i) => {
            const material = room.wallMaterials[i];
            const goal = cameraLocal.x * side > WALL_X - 0.05 ? 0.08 : 1;
            material.opacity += (goal - material.opacity) * Math.min(1, delta * 6);
            material.depthWrite = material.opacity > 0.95;
        });
    }

    canvas.start((delta) => {
        const progress = getProgress();

        moveCamera(progress, delta);
        scene.environmentIntensity = 0.42 + progress * 0.08;
        floor.update(renderer, scene, camera);
        floorShadows.update(renderer, scene);
        room.update(progress, delta);
        fadeWalls(delta);
        if (plinthShadows) plinthShadows.update(renderer, scene);
        renderer.render(scene, camera);
    });

    function dispose() {
        if (disposed) return;
        disposed = true;
        disposeObject(scene); // studio and car meshes
        environment.dispose();
        floor.dispose();
        floorShadows.dispose();
        if (plinthShadows) plinthShadows.dispose();
        canvas.dispose();
    }

    return { dispose };
}
