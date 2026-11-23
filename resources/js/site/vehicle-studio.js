/**
 * The eight-scene 3D studios:
 *  - the shared studio on every vehicle page
 *    (resources/views/pages/vehicle/studio.blade.php, data-vehicle-studio="studio")
 *  - the Jesko's dedicated experience
 *    (resources/views/pages/jesko/experience.blade.php, data-vehicle-studio="jesko")
 *
 * This small script is part of the main bundle. It:
 *  - follows the scroll progress through the 800svh section (0–1),
 *  - shows the matching caption ("03 / 08", title, text, figure) and
 *    the red progress bar along the bottom,
 *  - loads Three.js and the 3D scene only when needed (Vite puts that code in
 *    separate files automatically, because it is imported with import()).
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

    const isJesko = section.dataset.vehicleStudio === 'jesko';
    const start = isJesko ? startJesko : startStudio;

    // When to start the 3D scene. The shared studio starts when its section
    // is within one screen height. The Jesko waits until its section is
    // actually entering the screen (the visitor's first scroll): its model is
    // a 63 MB download, and the section follows a hero exactly one screen
    // tall, so its top edge already touches the screen on load. The -1px
    // bottom margin means "at least one pixel visible", not just touching.
    const nearScreen = new IntersectionObserver((entries) => {
        if (!entries.some((entry) => entry.isIntersecting)) return;
        nearScreen.disconnect();
        start(section, settings, () => progress);
    }, { rootMargin: isJesko ? '0px 0px -1px 0px' : '100% 0px' });
    nearScreen.observe(section);
}

/** The shared vehicle studio. */
async function startStudio(section, settings, getProgress) {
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

/** The Jesko experience, with its "3D asset status" box. */
async function startJesko(section, settings, getProgress) {
    const status = section.querySelector('[data-model-status]');
    const statusText = status.querySelector('[data-model-status-text]');
    // The status messages are written in Blade (data-loading-text, data-error-text).
    const showError = () => { statusText.textContent = status.dataset.errorText; };

    try {
        const { createJeskoExperienceScene } = await import('../three/jesko-experience');
        createJeskoExperienceScene({
            container: section.querySelector('[data-studio-canvas]'),
            settings,
            getProgress,
            onLoadProgress: (fraction) => {
                statusText.textContent = `${status.dataset.loadingText} ${Math.round(fraction * 100)}%`;
            },
            onModelReady: () => { status.hidden = true; },
            onModelError: showError,
        });
    } catch (error) {
        console.error('The 3D studio could not be started.', error);
        statusText.textContent = '3D studio unavailable in this browser';
    }
}
