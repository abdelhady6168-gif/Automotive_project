/**
 * Scroll reveal (concept: <Reveal> built with the motion library).
 *
 * Elements marked data-reveal start hidden (see components.css) and fade up
 * once when they come into view, using the concept's settings: 28px rise,
 * 700ms, ease cubic-bezier(.22, 1, .36, 1), triggered 8% inside the viewport,
 * only once. Users who prefer reduced motion see the content immediately.
 */
export function initReveal() {
    const elements = document.querySelectorAll('[data-reveal]');
    if (!elements.length) return;

    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reducedMotion || !('IntersectionObserver' in window)) {
        elements.forEach((element) => element.classList.add('is-revealed'));
        return;
    }

    const observer = new IntersectionObserver(
        (entries) => {
            for (const entry of entries) {
                if (!entry.isIntersecting) continue;
                entry.target.classList.add('is-revealed');
                observer.unobserve(entry.target); // once only
            }
        },
        { rootMargin: '-8%' },
    );

    elements.forEach((element) => observer.observe(element));
}
