/**
 * The Admin Panel's 3D preview (admin/models/viewer.blade.php).
 *
 * Plain Three.js with OrbitControls (drag to rotate, scroll to zoom,
 * right-drag to pan). Models are loaded with createGLTFLoader() from the
 * public site's model-loader.js, so a model that previews correctly here
 * also decodes on the public pages (Meshopt and Draco included).
 *
 * This file is imported only when "Preview" is first clicked (a dynamic
 * import in model-page.js), so Three.js is not downloaded by other admin pages.
 *
 *   const viewer = createModelViewer(stageElement);
 *   const { triangles } = await viewer.show(url);   // replaces the previous model
 *   viewer.reset();                                 // fit the camera again
 *   viewer.setEnvironmentIntensity(0.5);            // reflection strength 0–1 (default 0.5)
 */
import * as THREE from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';
import { RoomEnvironment } from 'three/addons/environments/RoomEnvironment.js';
import { createGLTFLoader, disposeObject } from '../three/model-loader';

/** The preview's starting environment (reflection) strength, 0–1. */
export const DEFAULT_ENVIRONMENT_INTENSITY = 0.5;

export function createModelViewer(stage, { environmentIntensity: initialEnvironmentIntensity = DEFAULT_ENVIRONMENT_INTENSITY } = {}) {
    const renderer = new THREE.WebGLRenderer({ antialias: true });
    renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
    renderer.toneMapping = THREE.ACESFilmicToneMapping;
    renderer.outputColorSpace = THREE.SRGBColorSpace;
    renderer.setClearColor(0x000000, 0); // the stage's CSS background shows through
    stage.appendChild(renderer.domElement);

    const scene = new THREE.Scene();
    // Neutral studio lighting, so materials look as they are authored.
    const pmrem = new THREE.PMREMGenerator(renderer);
    scene.environment = pmrem.fromScene(new RoomEnvironment(), 0.04).texture;
    pmrem.dispose();
    // RoomEnvironment at full strength washes out very metallic paints (e.g.
    // the BMW M3), so the preview starts at half strength, like the Jesko
    // experience (0.42–0.50). Only this preview's own scene is affected.
    scene.environmentIntensity = initialEnvironmentIntensity;

    const camera = new THREE.PerspectiveCamera(40, 16 / 9, 0.01, 1000);
    const controls = new OrbitControls(camera, renderer.domElement);
    controls.addEventListener('change', render);

    const loader = createGLTFLoader();
    let current = null;
    let fitted = false;
    let request = 0;

    function render() {
        renderer.render(scene, camera);
    }

    function resize() {
        const { clientWidth: width, clientHeight: height } = stage;
        if (width === 0 || height === 0) return;
        renderer.setSize(width, height, false);
        camera.aspect = width / height;
        camera.updateProjectionMatrix();
        render();
    }
    new ResizeObserver(resize).observe(stage);

    /** Places the camera so the whole model is in view, from the front three-quarter. */
    function fit() {
        if (!current) return;
        const box = new THREE.Box3().setFromObject(current);
        const size = box.getSize(new THREE.Vector3());
        const centre = box.getCenter(new THREE.Vector3());
        const radius = Math.max(size.length() / 2, 0.001);
        const distance = radius / Math.sin(THREE.MathUtils.degToRad(camera.fov / 2));

        camera.near = distance / 100;
        camera.far = distance * 100;
        camera.updateProjectionMatrix();
        camera.position.copy(centre).add(new THREE.Vector3(1, 0.45, 1).normalize().multiplyScalar(distance));
        controls.target.copy(centre);
        controls.update();
        fitted = true;
        render();
    }

    /**
     * Loads a model and shows it instead of the previous one. The camera is
     * fitted only for the first model (or after reset()), so switching
     * between an original and its optimised copy keeps the same view.
     * Resolves with { triangles }; rejects if the file cannot be loaded.
     */
    function show(url, onProgress = () => {}) {
        const thisRequest = ++request;

        return new Promise((resolve, reject) => {
            loader.load(
                url,
                (gltf) => {
                    if (thisRequest !== request) {
                        disposeObject(gltf.scene); // a newer request replaced this one
                        return reject(new Error('superseded'));
                    }
                    if (current) {
                        scene.remove(current);
                        disposeObject(current);
                    }
                    current = gltf.scene;
                    scene.add(current);

                    let triangles = 0;
                    current.traverse((object) => {
                        if (!object.isMesh) return;
                        const geometry = object.geometry;
                        triangles += (geometry.index ? geometry.index.count : geometry.attributes.position.count) / 3;
                    });

                    resize();
                    if (!fitted) fit();
                    render();
                    resolve({ triangles: Math.round(triangles) });
                },
                (event) => {
                    if (event.lengthComputable) onProgress(event.loaded / event.total);
                },
                reject,
            );
        });
    }

    function reset() {
        fitted = false;
        fit();
    }

    resize();
    /** Changes the reflection strength (0–1) and redraws at once (no reload). */
    function setEnvironmentIntensity(value) {
        scene.environmentIntensity = THREE.MathUtils.clamp(Number(value), 0, 1);
        render();
    }

    return { show, reset, setEnvironmentIntensity };
}
