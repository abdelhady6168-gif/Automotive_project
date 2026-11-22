/**
 * Scroll progress through a tall section (concept: src/hooks/useScrollProgress.ts).
 *
 * 0 = the section's top has reached the top of the screen,
 * 1 = its bottom has reached the bottom of the screen.
 * Because the value comes from the scroll position (not the scroll
 * direction), scrolling back up simply plays the sequence in reverse.
 *
 * onChange(progress) is called at most once per animation frame, and only
 * when the value has changed noticeably (by more than 0.001).
 */
export function watchScrollProgress(element, onChange) {
    let progress = null;
    let frame = 0;

    const update = () => {
        frame = 0;
        const rect = element.getBoundingClientRect();
        const distance = element.offsetHeight - window.innerHeight;
        const next = Math.min(1, Math.max(0, -rect.top / Math.max(1, distance)));
        if (progress === null || Math.abs(progress - next) > 0.001) {
            progress = next;
            onChange(progress);
        }
    };
    const request = () => {
        if (!frame) frame = requestAnimationFrame(update);
    };

    update();
    window.addEventListener('scroll', request, { passive: true });
    window.addEventListener('resize', request);
}
