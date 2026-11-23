/**
 * The canvas, renderer and animation loop shared by both 3D studios
 * (concept: the <Canvas> element of React Three Fiber, with the concept's
 * settings: antialias, ACES tone mapping, PCF shadows, pixel ratio 1–1.5).
 *
 * - The canvas always fills `container`, and the camera's aspect ratio
 *   follows it (ResizeObserver).
 * - The loop draws one frame straight away, then only renders while the
 *   container is on screen (IntersectionObserver), saving battery and GPU time.
 * - THREE.Timer measures the seconds between frames ("delta"), which the
 *   studios use to ease the camera smoothly at any frame rate.
 *
 * Throws when WebGL is not available.
 */
import * as THREE from 'three';

export function createStudioCanvas(container, camera, { onContextLost = () => {} } = {}) {
    const renderer = new THREE.WebGLRenderer({ powerPreference: 'high-performance', antialias: true, alpha: true });
    renderer.toneMapping = THREE.ACESFilmicToneMapping;
    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = THREE.PCFShadowMap;
    renderer.setPixelRatio(Math.min(Math.max(1, window.devicePixelRatio), 1.5)); // dpr [1, 1.5]
    renderer.domElement.style.display = 'block';
    container.append(renderer.domElement);

    // The current canvas size in CSS pixels (the Jesko camera rig reads it).
    const size = { width: 1, height: 1 };

    function resize() {
        const { width, height } = container.getBoundingClientRect();
        if (width === 0 || height === 0) return;
        size.width = width;
        size.height = height;
        renderer.setSize(width, height);
        camera.aspect = width / height;
        camera.updateProjectionMatrix();
    }
    resize();
    const resizeObserver = new ResizeObserver(resize);
    resizeObserver.observe(container);

    const timer = new THREE.Timer();
    let visibilityObserver = null;

    /** Starts the animation loop; renderFrame(delta) draws one frame. */
    function start(renderFrame) {
        const loop = (timestamp) => {
            timer.update(timestamp);
            renderFrame(timer.getDelta());
        };
        loop(performance.now()); // the first image, before the visitor arrives
        visibilityObserver = new IntersectionObserver(([entry]) => {
            renderer.setAnimationLoop(entry.isIntersecting ? loop : null);
        });
        visibilityObserver.observe(container);
    }

    renderer.domElement.addEventListener('webglcontextlost', () => {
        console.error('The 3D studio lost its WebGL context.');
        onContextLost();
    });

    function dispose() {
        renderer.setAnimationLoop(null);
        if (visibilityObserver) visibilityObserver.disconnect();
        resizeObserver.disconnect();
        renderer.dispose();
        renderer.domElement.remove();
    }

    return { renderer, size, start, dispose };
}
