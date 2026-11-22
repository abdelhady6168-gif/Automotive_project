/**
 * Vehicle photographs that fail to load are replaced by a "Source image
 * unavailable" box (concept: the onError fallback in VehicleImageFigure.tsx).
 *
 * Markup (resources/views/components/vehicle-image-figure.blade.php):
 *   <figure data-image-figure> <img> … <template data-image-fallback>…</template> </figure>
 */

function showFallback(image) {
    const figure = image.closest('[data-image-figure]');
    const template = figure?.querySelector('template[data-image-fallback]');
    if (template) figure.replaceWith(template.content.cloneNode(true));
}

export function initImageFallback() {
    // Image errors do not bubble, so listen in the capture phase on the document.
    document.addEventListener(
        'error',
        (event) => {
            if (event.target instanceof HTMLImageElement) showFallback(event.target);
        },
        true,
    );

    // Images that already failed before this script ran.
    document.querySelectorAll('[data-image-figure] img').forEach((image) => {
        if (image.complete && image.naturalWidth === 0 && image.getAttribute('src')) showFallback(image);
    });
}
