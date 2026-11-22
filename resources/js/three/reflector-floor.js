/**
 * The studio's reflective floor.
 *
 * Ported from drei's MeshReflectorMaterial and BlurPass (@react-three/drei
 * 10.7.9, MIT licence, https://github.com/pmndrs/drei), which the concept
 * uses with these settings:
 *   color #080808, roughness 0.72, metalness 0.45,
 *   blur [300, 100], resolution 512, mixBlur 0.7, mixStrength 2
 * Only the code paths these settings use are kept (no depth, distortion or
 * normal-map variants), so the result is the same as the concept's floor.
 *
 * How it works, every frame:
 *  1. A "virtual camera" is placed at the mirror image of the real camera
 *     below the floor, and the scene is rendered from there into a texture
 *     (the reflection). An oblique clip plane cuts away everything below
 *     the floor.
 *  2. A copy of that texture is blurred.
 *  3. The floor's normal MeshStandardMaterial mixes the sharp and blurred
 *     reflections into its colour (shader code added with onBeforeCompile).
 */
import * as THREE from 'three';

export function createReflectorFloor({
    size = 40,
    color = '#080808',
    roughness = 0.72,
    metalness = 0.45,
    resolution = 512,
    blur = [300, 100],
    mixBlur = 0.7,
    mixStrength = 2,
} = {}) {
    // Render targets: the reflection (with a depth texture, as in drei) and its blurred copy.
    const targetOptions = { minFilter: THREE.LinearFilter, magFilter: THREE.LinearFilter, type: THREE.HalfFloatType };
    const reflection = new THREE.WebGLRenderTarget(resolution, resolution, targetOptions);
    reflection.depthBuffer = true;
    reflection.depthTexture = new THREE.DepthTexture(resolution, resolution);
    reflection.depthTexture.format = THREE.DepthFormat;
    reflection.depthTexture.type = THREE.UnsignedShortType;
    const blurredReflection = new THREE.WebGLRenderTarget(resolution, resolution, targetOptions);

    const blurPass = createBlurPass(resolution, blur[0], blur[1]);

    // The floor material: a standard material with the reflection mixed in.
    const textureMatrix = new THREE.Matrix4();
    const uniforms = {
        tDiffuse: { value: reflection.texture },
        tDiffuseBlur: { value: blurredReflection.texture },
        textureMatrix: { value: textureMatrix },
        mixBlur: { value: mixBlur },
        mixStrength: { value: mixStrength },
        mirror: { value: 0 },
        mixContrast: { value: 1 },
    };
    const material = new THREE.MeshStandardMaterial({ color, roughness, metalness });
    material.defines.USE_BLUR = '';
    material.onBeforeCompile = (shader) => {
        Object.assign(shader.uniforms, uniforms);

        // Vertex shader: where this point of the floor lands in the reflection texture.
        shader.vertexShader = `
            uniform mat4 textureMatrix;
            varying vec4 my_vUv;
            ${shader.vertexShader}`.replace('#include <project_vertex>', `#include <project_vertex>
            my_vUv = textureMatrix * vec4( position, 1.0 );
            gl_Position = projectionMatrix * modelViewMatrix * vec4( position, 1.0 );`);

        // Fragment shader: blend sharp and blurred reflection (the rougher the
        // floor, the more blur), then brighten the floor colour with it.
        shader.fragmentShader = `
            uniform sampler2D tDiffuse;
            uniform sampler2D tDiffuseBlur;
            uniform float mixBlur;
            uniform float mirror;
            uniform float mixStrength;
            uniform float mixContrast;
            varying vec4 my_vUv;
            ${shader.fragmentShader}`.replace('#include <emissivemap_fragment>', `#include <emissivemap_fragment>
            vec4 merge = texture2DProj( tDiffuse, my_vUv );
            vec4 blur = texture2DProj( tDiffuseBlur, my_vUv );
            float blurFactor = min( 1.0, mixBlur * roughness );
            merge = mix( merge, blur, blurFactor );

            vec4 newMerge = vec4( 0.0, 0.0, 0.0, 1.0 );
            newMerge.r = ( merge.r - 0.5 ) * mixContrast + 0.5;
            newMerge.g = ( merge.g - 0.5 ) * mixContrast + 0.5;
            newMerge.b = ( merge.b - 0.5 ) * mixContrast + 0.5;

            diffuseColor.rgb = diffuseColor.rgb * ( ( 1.0 - min( 1.0, mirror ) ) + newMerge.rgb * mixStrength );`);
    };

    const mesh = new THREE.Mesh(new THREE.PlaneGeometry(size, size), material);
    mesh.rotation.x = -Math.PI / 2;
    mesh.receiveShadow = true;

    // Reused every frame (no garbage per frame).
    const virtualCamera = new THREE.PerspectiveCamera();
    const reflectorPlane = new THREE.Plane();
    const normal = new THREE.Vector3();
    const reflectorWorldPosition = new THREE.Vector3();
    const cameraWorldPosition = new THREE.Vector3();
    const rotationMatrix = new THREE.Matrix4();
    const lookAtPosition = new THREE.Vector3();
    const clipPlane = new THREE.Vector4();
    const view = new THREE.Vector3();
    const target = new THREE.Vector3();
    const q = new THREE.Vector4();

    /** Places the virtual camera; returns false when the floor faces away from the camera. */
    function placeVirtualCamera(camera) {
        reflectorWorldPosition.setFromMatrixPosition(mesh.matrixWorld);
        cameraWorldPosition.setFromMatrixPosition(camera.matrixWorld);
        rotationMatrix.extractRotation(mesh.matrixWorld);
        normal.set(0, 0, 1).applyMatrix4(rotationMatrix);

        view.subVectors(reflectorWorldPosition, cameraWorldPosition);
        if (view.dot(normal) > 0) return false;
        view.reflect(normal).negate().add(reflectorWorldPosition);

        rotationMatrix.extractRotation(camera.matrixWorld);
        lookAtPosition.set(0, 0, -1).applyMatrix4(rotationMatrix).add(cameraWorldPosition);
        target.subVectors(reflectorWorldPosition, lookAtPosition).reflect(normal).negate().add(reflectorWorldPosition);

        virtualCamera.position.copy(view);
        virtualCamera.up.set(0, 1, 0).applyMatrix4(rotationMatrix).reflect(normal);
        virtualCamera.lookAt(target);
        virtualCamera.far = camera.far;
        virtualCamera.updateMatrixWorld();
        virtualCamera.projectionMatrix.copy(camera.projectionMatrix);

        // Maps a floor position to its pixel in the reflection texture.
        textureMatrix.set(0.5, 0.0, 0.0, 0.5, 0.0, 0.5, 0.0, 0.5, 0.0, 0.0, 0.5, 0.5, 0.0, 0.0, 0.0, 1.0);
        textureMatrix.multiply(virtualCamera.projectionMatrix);
        textureMatrix.multiply(virtualCamera.matrixWorldInverse);
        textureMatrix.multiply(mesh.matrixWorld);

        // Oblique near plane = the floor, so nothing below it is reflected.
        // (Eric Lengyel, http://www.terathon.com/code/oblique.html)
        reflectorPlane.setFromNormalAndCoplanarPoint(normal, reflectorWorldPosition);
        reflectorPlane.applyMatrix4(virtualCamera.matrixWorldInverse);
        clipPlane.set(reflectorPlane.normal.x, reflectorPlane.normal.y, reflectorPlane.normal.z, reflectorPlane.constant);
        const projection = virtualCamera.projectionMatrix.elements;
        q.x = (Math.sign(clipPlane.x) + projection[8]) / projection[0];
        q.y = (Math.sign(clipPlane.y) + projection[9]) / projection[5];
        q.z = -1.0;
        q.w = (1.0 + projection[10]) / projection[14];
        clipPlane.multiplyScalar(2.0 / clipPlane.dot(q));
        projection[2] = clipPlane.x;
        projection[6] = clipPlane.y;
        projection[10] = clipPlane.z + 1.0;
        projection[14] = clipPlane.w;
        return true;
    }

    /** Renders the reflection. Call once per frame, before the main render. */
    function update(renderer, scene, camera) {
        mesh.visible = false; // the floor must not reflect itself
        const shadowAutoUpdate = renderer.shadowMap.autoUpdate;
        if (placeVirtualCamera(camera)) {
            renderer.shadowMap.autoUpdate = false; // reuse this frame's shadows
            renderer.setRenderTarget(reflection);
            renderer.state.buffers.depth.setMask(true);
            if (!renderer.autoClear) renderer.clear();
            renderer.render(scene, virtualCamera);
            blurPass.render(renderer, reflection, blurredReflection);
        }
        renderer.shadowMap.autoUpdate = shadowAutoUpdate;
        mesh.visible = true;
        renderer.setRenderTarget(null);
    }

    function dispose() {
        reflection.depthTexture.dispose();
        reflection.dispose();
        blurredReflection.dispose();
        blurPass.dispose();
        mesh.geometry.dispose();
        material.dispose();
    }

    return { mesh, update, dispose };
}

/**
 * drei's BlurPass with its ConvolutionMaterial: a Kawase-style blur that
 * renders the image back and forth between two targets, sampling four
 * diagonal neighbours a little further apart in every pass.
 */
function createBlurPass(resolution, width, height) {
    const options = {
        minFilter: THREE.LinearFilter,
        magFilter: THREE.LinearFilter,
        stencilBuffer: false,
        depthBuffer: false,
        type: THREE.HalfFloatType,
    };
    const targetA = new THREE.WebGLRenderTarget(resolution, resolution, options);
    const targetB = targetA.clone();

    const texelSize = new THREE.Vector2(1 / width, 1 / height);
    const material = new THREE.ShaderMaterial({
        uniforms: {
            inputBuffer: { value: null },
            texelSize: { value: texelSize },
            halfTexelSize: { value: texelSize.clone().multiplyScalar(0.5) },
            kernel: { value: 0 },
            scale: { value: 1 },
        },
        vertexShader: `
            uniform vec2 texelSize;
            uniform vec2 halfTexelSize;
            uniform float kernel;
            uniform float scale;
            varying vec2 vUv0;
            varying vec2 vUv1;
            varying vec2 vUv2;
            varying vec2 vUv3;

            void main() {
                vec2 uv = position.xy * 0.5 + 0.5;
                vec2 dUv = ( texelSize * vec2( kernel ) + halfTexelSize ) * scale;
                vUv0 = vec2( uv.x - dUv.x, uv.y + dUv.y );
                vUv1 = vec2( uv.x + dUv.x, uv.y + dUv.y );
                vUv2 = vec2( uv.x + dUv.x, uv.y - dUv.y );
                vUv3 = vec2( uv.x - dUv.x, uv.y - dUv.y );
                gl_Position = vec4( position.xy, 1.0, 1.0 );
            }`,
        fragmentShader: `
            #include <common>
            #include <dithering_pars_fragment>
            uniform sampler2D inputBuffer;
            varying vec2 vUv0;
            varying vec2 vUv1;
            varying vec2 vUv2;
            varying vec2 vUv3;

            void main() {
                vec4 sum = texture2D( inputBuffer, vUv0 );
                sum += texture2D( inputBuffer, vUv1 );
                sum += texture2D( inputBuffer, vUv2 );
                sum += texture2D( inputBuffer, vUv3 );
                gl_FragColor = sum * 0.25;
                #include <dithering_fragment>
                #include <tonemapping_fragment>
                #include <colorspace_fragment>
            }`,
        blending: THREE.NoBlending,
        depthWrite: false,
        depthTest: false,
    });
    material.toneMapped = false;
    const kernel = [0, 1, 2, 2, 3];

    // One triangle that covers the whole target.
    const geometry = new THREE.BufferGeometry();
    geometry.setAttribute('position', new THREE.BufferAttribute(new Float32Array([-1, -1, 0, 3, -1, 0, -1, 3, 0]), 3));
    geometry.setAttribute('uv', new THREE.BufferAttribute(new Float32Array([0, 0, 2, 0, 0, 2]), 2));
    const screen = new THREE.Mesh(geometry, material);
    screen.frustumCulled = false;
    const scene = new THREE.Scene();
    scene.add(screen);
    const camera = new THREE.Camera();

    function render(renderer, input, output) {
        let last = input;
        for (let i = 0; i < kernel.length; i++) {
            const isLastPass = i === kernel.length - 1;
            const destination = isLastPass ? output : (i % 2 === 0 ? targetA : targetB);
            material.uniforms.kernel.value = kernel[i];
            material.uniforms.inputBuffer.value = last.texture;
            renderer.setRenderTarget(destination);
            renderer.render(scene, camera);
            last = destination;
        }
    }

    function dispose() {
        targetA.dispose();
        targetB.dispose();
        geometry.dispose();
        material.dispose();
    }

    return { render, dispose };
}
