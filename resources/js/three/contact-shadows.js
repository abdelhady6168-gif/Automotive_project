/**
 * Soft "contact" shadows on the floor.
 *
 * Ported from drei's ContactShadows (@react-three/drei 10.7.9, MIT licence,
 * https://github.com/pmndrs/drei). The concept uses it with
 *   position [0, 0.01, 0], opacity 0.45, scale 8, blur 2.5, far 4.
 *
 * How it works: an orthographic camera at the floor renders the scene's depth
 * (how close each object is) into a texture, which is blurred twice and shown
 * on a transparent plane. Objects close to the floor leave darker shadows.
 */
import * as THREE from 'three';
import { HorizontalBlurShader } from 'three/addons/shaders/HorizontalBlurShader.js';
import { VerticalBlurShader } from 'three/addons/shaders/VerticalBlurShader.js';

export function createContactShadows({
    position = [0, 0, 0],
    opacity = 1,
    scale = 10,
    blur = 1,
    near = 0,
    far = 10,
    resolution = 512,
    frames = Infinity, // how many times to render; 1 = once, for shadows that never change
    color = '#000000',
} = {}) {
    const [width, height] = Array.isArray(scale) ? scale : [scale, scale];

    const renderTarget = new THREE.WebGLRenderTarget(resolution, resolution);
    const renderTargetBlur = new THREE.WebGLRenderTarget(resolution, resolution);
    renderTarget.texture.generateMipmaps = renderTargetBlur.texture.generateMipmaps = false;
    // React Three Fiber automatically marks a texture used as a material's
    // `map` as sRGB; the concept's shadows are drawn that way, so we do too.
    renderTarget.texture.colorSpace = THREE.SRGBColorSpace;

    const planeGeometry = new THREE.PlaneGeometry(width, height).rotateX(Math.PI / 2);
    const blurPlane = new THREE.Mesh(planeGeometry);

    // Depth material, changed so that it draws a coloured, fading shadow.
    const depthMaterial = new THREE.MeshDepthMaterial();
    depthMaterial.depthTest = depthMaterial.depthWrite = false;
    depthMaterial.onBeforeCompile = (shader) => {
        shader.uniforms = { ...shader.uniforms, ucolor: { value: new THREE.Color(color) } };
        shader.fragmentShader = shader.fragmentShader.replace('void main() {', `uniform vec3 ucolor;
            void main() {
            `);
        shader.fragmentShader = shader.fragmentShader.replace(
            'vec4( vec3( 1.0 - fragCoordZ ), opacity );',
            // Colour the shadow; multiply by the falloff so the centre stays darker.
            'vec4( ucolor * fragCoordZ * 2.0, ( 1.0 - fragCoordZ ) * 1.0 );',
        );
    };

    const horizontalBlurMaterial = new THREE.ShaderMaterial(HorizontalBlurShader);
    const verticalBlurMaterial = new THREE.ShaderMaterial(VerticalBlurShader);
    verticalBlurMaterial.depthTest = horizontalBlurMaterial.depthTest = false;

    // The visible shadow plane and the camera, in the same arrangement as drei.
    const group = new THREE.Group();
    group.rotation.x = Math.PI / 2;
    group.position.fromArray(position);

    const shadowMesh = new THREE.Mesh(
        planeGeometry,
        new THREE.MeshBasicMaterial({ transparent: true, map: renderTarget.texture, opacity, depthWrite: false }),
    );
    shadowMesh.scale.set(1, -1, 1);
    shadowMesh.rotation.set(-Math.PI / 2, 0, 0);

    const shadowCamera = new THREE.OrthographicCamera(-width / 2, width / 2, height / 2, -height / 2, near, far);
    group.add(shadowMesh, shadowCamera);

    function blurShadows(renderer, amount) {
        blurPlane.visible = true;

        blurPlane.material = horizontalBlurMaterial;
        horizontalBlurMaterial.uniforms.tDiffuse.value = renderTarget.texture;
        horizontalBlurMaterial.uniforms.h.value = amount / 256;
        renderer.setRenderTarget(renderTargetBlur);
        renderer.render(blurPlane, shadowCamera);

        blurPlane.material = verticalBlurMaterial;
        verticalBlurMaterial.uniforms.tDiffuse.value = renderTargetBlur.texture;
        verticalBlurMaterial.uniforms.v.value = amount / 256;
        renderer.setRenderTarget(renderTarget);
        renderer.render(blurPlane, shadowCamera);

        blurPlane.visible = false;
    }

    let count = 0;

    /** Redraws the shadows. Call once per frame, before the main render. */
    function update(renderer, scene) {
        if (count >= frames) return;
        count++;

        const background = scene.background;
        const overrideMaterial = scene.overrideMaterial;
        group.visible = false;
        scene.background = null;
        scene.overrideMaterial = depthMaterial;

        renderer.setRenderTarget(renderTarget);
        renderer.render(scene, shadowCamera);
        blurShadows(renderer, blur);
        blurShadows(renderer, blur * 0.4); // a second, finer pass smooths the edges

        renderer.setRenderTarget(null);
        group.visible = true;
        scene.overrideMaterial = overrideMaterial;
        scene.background = background;
    }

    function dispose() {
        renderTarget.dispose();
        renderTargetBlur.dispose();
        planeGeometry.dispose();
        depthMaterial.dispose();
        horizontalBlurMaterial.dispose();
        verticalBlurMaterial.dispose();
        shadowMesh.material.dispose();
    }

    return { group, update, dispose };
}
