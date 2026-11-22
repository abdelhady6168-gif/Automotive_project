/**
 * The eight-scene 3D studio on a vehicle page
 * (resources/views/pages/vehicle/studio.blade.php).
 *
 * This small script is part of the main bundle. It:
 *  - follows the scroll progress through the 800svh section (0–1),
 *  - shows the matching caption ("03 / 08", title, text, figure) and
 *    the red progress bar along the bottom,
 *  - loads Three.js and the 3D scene only when the section comes near the
 *    screen (Vite puts that code in a separate file automatically, because
 *    it is imported with import()).
 * Captions work even before, or without, the 3D scene.
 */
import { watchScrollProgress } from './scroll-progress';

const SCENE_COUNT = 8;

export function initVehicleStudio() {
    const section = document.querySelector('[data-vehicle-studio]');
    if (!section) return;

    const settings = JSON.parse(section.querySelector('[data-studio-config]').textContent);
    const number = section.querySelector('[data-scene-number]');
    const title = section.querySelector('[data-scene-title]');
    const copy = section.querySelector('[data-scene-copy]');
    const stat = section.querySelector('[data-scene-stat]');
    const progressBar = section.querySelector('[data-studio-progress]');

    let progress = 0;
    let shownScene = 0; // Blade renders the first scene

    watchScrollProgress(section, (next) => {
        progress = next;
        progressBar.style.width = `${progress * 100}%`;

        const scene = Math.min(SCENE_COUNT - 1, Math.floor(progress * SCENE_COUNT));
        if (scene !== shownScene) {
            shownScene = scene;
            const caption = settings.scenes[scene];
            number.firstChild.nodeValue = String(scene + 1).padStart(2, '0'); // "03" of "03 / 08"
            title.textContent = caption.title;
            copy.textContent = caption.copy;
            stat.textContent = caption.stat;
        }
    });

    // Start the 3D scene when the section is within one screen height.
    const nearScreen = new IntersectionObserver((entries) => {
        if (!entries.some((entry) => entry.isIntersecting)) return;
        nearScreen.disconnect();
        start3D(section, settings, () => progress);
    }, { rootMargin: '100% 0px' });
    nearScreen.observe(section);
}

async function start3D(section, settings, getProgress) {
    const preparing = section.querySelector('[data-studio-preparing]');
    preparing.hidden = false; // "Preparing 3D studio"

    try {
        const { createVehicleStudioScene } = await import('../three/vehicle-studio-scene');
        createVehicleStudioScene({
            container: section.querySelector('[data-studio-canvas]'),
            settings,
            getProgress,
            onFirstFrame: () => { preparing.hidden = true; },
        });
    } catch (error) {
        // No WebGL, or the 3D code failed to download: the captions keep working.
        console.error('The 3D studio could not be started.', error);
        preparing.querySelector('p').textContent = '3D studio unavailable in this browser';
    }
}
