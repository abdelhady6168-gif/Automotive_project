/**
 * Loading vehicle models (.glb / .gltf files) with Three.js' GLTFLoader.
 *
 * Compressed models are supported (Stage 7D), with decoders that come with
 * the installed three package, never from an external CDN:
 *   EXT_meshopt_compression     MeshoptDecoder (bundled by Vite)
 *   KHR_draco_mesh_compression  DRACOLoader, which loads its WebAssembly
 *                               decoder from /vendor/draco/ (copied from three)
 * Uncompressed models (like the current Jesko file) load exactly as before:
 * the decoders are only used when a file needs them.
 */
import * as THREE from 'three';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import { DRACOLoader } from 'three/addons/loaders/DRACOLoader.js';
import { MeshoptDecoder } from 'three/addons/libs/meshopt_decoder.module.js';

let dracoLoader = null;

/**
 * One shared Draco loader (it keeps its decoder worker alive between models).
 * It uses the WebAssembly decoder (draco_wasm_wrapper.js + draco_decoder.wasm)
 * by default; the decoder files are only downloaded when a Draco model loads.
 */
function sharedDracoLoader() {
    if (!dracoLoader) {
        dracoLoader = new DRACOLoader().setDecoderPath('/vendor/draco/');
    }
    return dracoLoader;
}

/** A GLTFLoader that can also read Meshopt- and Draco-compressed files. */
export function createGLTFLoader() {
    return new GLTFLoader().setMeshoptDecoder(MeshoptDecoder).setDRACOLoader(sharedDracoLoader());
}

/**
 * Downloads and parses a model.
 * onProgress(fraction) is called while downloading (0–1), when the server
 * reports the file size.
 * Resolves with the model's scene (a THREE.Group).
 */
export function loadModel(url, onProgress = () => {}) {
    return new Promise((resolve, reject) => {
        createGLTFLoader().load(
            url,
            (gltf) => resolve(gltf.scene),
            (event) => {
                if (event.lengthComputable) onProgress(event.loaded / event.total);
            },
            reject,
        );
    });
}

/**
 * Prepares a loaded model for the studio: every mesh casts and receives
 * shadows, and textures stay sharp at grazing angles (anisotropic filtering).
 */
export function prepareModel(model, renderer) {
    const anisotropy = Math.min(8, renderer.capabilities.getMaxAnisotropy());
    const textureSlots = ['map', 'normalMap', 'roughnessMap', 'metalnessMap', 'aoMap', 'emissiveMap'];

    model.traverse((object) => {
        if (!object.isMesh) return;
        object.castShadow = true;
        object.receiveShadow = true;
        const materials = Array.isArray(object.material) ? object.material : [object.material];
        for (const material of materials) {
            for (const slot of textureSlots) {
                if (material[slot]) material[slot].anisotropy = anisotropy;
            }
        }
    });
}

/**
 * Wraps the model in a group that centres it on X/Z and stands its lowest
 * point on y = 0. Models from different sources use different origins; after
 * this, the configured position, rotation and scale work the same way for
 * every vehicle.
 */
export function centreOnGround(model) {
    const box = new THREE.Box3().setFromObject(model);
    const centre = box.getCenter(new THREE.Vector3());
    const wrapper = new THREE.Group();
    wrapper.add(model);
    wrapper.position.set(-centre.x, -box.min.y, -centre.z);
    return wrapper;
}

/** Frees the GPU memory used by an object and everything inside it. */
export function disposeObject(root) {
    root.traverse((object) => {
        if (object.geometry) object.geometry.dispose();
        const materials = !object.material ? [] : Array.isArray(object.material) ? object.material : [object.material];
        for (const material of materials) {
            for (const value of Object.values(material)) {
                if (value && value.isTexture) value.dispose();
            }
            material.dispose();
        }
    });
}
