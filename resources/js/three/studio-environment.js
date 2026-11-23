/**
 * Studio reflections from glowing light panels (the Jesko experience).
 *
 * Ported from drei's Environment (with children) and Lightformer
 * (@react-three/drei 10.7.9, MIT licence, https://github.com/pmndrs/drei).
 *
 * Paint, glass and metal need something to reflect. Instead of downloading
 * an HDR photograph of a studio, a few bright rectangles ("light panels")
 * are placed in a separate, empty scene, and a CubeCamera photographs that
 * scene once in all six directions. The result becomes scene.environment,
 * which every standard material then reflects. Nothing is fetched.
 */
import * as THREE from 'three';

/**
 * panels: [{ color, intensity, position: [x, y, z], scale: [width, height] }]
 * Each panel faces the centre of the studio.
 */
export function createLightPanelEnvironment(renderer, scene, panels, { resolution = 256 } = {}) {
    const panelScene = new THREE.Scene();

    for (const panel of panels) {
        const material = new THREE.MeshBasicMaterial({ toneMapped: false, side: THREE.DoubleSide });
        material.color.set(panel.color).multiplyScalar(panel.intensity); // brighter than white = a light source
        const mesh = new THREE.Mesh(new THREE.PlaneGeometry(1, 1), material);
        mesh.position.fromArray(panel.position);
        mesh.scale.set(panel.scale[0], panel.scale[1], 1);
        mesh.lookAt(0, 0, 0);
        panelScene.add(mesh);
    }

    const target = new THREE.WebGLCubeRenderTarget(resolution);
    target.texture.type = THREE.HalfFloatType;
    const cubeCamera = new THREE.CubeCamera(0.1, 1000, target);
    panelScene.add(cubeCamera);

    // Photograph the panels once (they never move).
    const autoClear = renderer.autoClear;
    renderer.autoClear = true;
    cubeCamera.update(renderer, panelScene);
    renderer.autoClear = autoClear;

    scene.environment = target.texture;

    function dispose() {
        panelScene.traverse((object) => {
            if (object.isMesh) {
                object.geometry.dispose();
                object.material.dispose();
            }
        });
        target.dispose();
    }

    return { dispose };
}
