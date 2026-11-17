/**
 * Opens and closes the site's overlays: mobile menu, search and compare.
 *
 * Each overlay is a native <dialog>. showModal() gives us, for free:
 * focus kept inside the overlay, the page behind made inert, Escape to close,
 * and focus returned to the opening button on close.
 *
 * Markup hooks:
 *   data-dialog-open="id"   on a button: opens <dialog id="id">
 *   data-dialog-close       on a button/link inside a dialog: closes that dialog
 *   data-lock-scroll        on a dialog: stops the page scrolling while open (concept: menu + search)
 *   data-close-at-desktop   on a dialog: closes itself when the window reaches the desktop layout
 */

const DESKTOP = window.matchMedia('(min-width: 1024px)');

function openDialog(dialog) {
    if (dialog.open) return;
    dialog.showModal();
    if (dialog.hasAttribute('data-lock-scroll')) {
        document.body.style.overflow = 'hidden';
    }
    // Lets other modules react, e.g. search.js focuses its input.
    dialog.dispatchEvent(new CustomEvent('site-dialog:open'));
}

function releaseScrollLock() {
    const stillLocked = document.querySelector('dialog[open][data-lock-scroll]');
    if (!stillLocked) {
        document.body.style.overflow = '';
    }
}

export function initDialogs() {
    // One listener for the whole page ("event delegation") handles every button.
    document.addEventListener('click', (event) => {
        const closer = event.target.closest('[data-dialog-close]');
        const opener = event.target.closest('[data-dialog-open]');

        // Close first, so "Compare" in the mobile menu closes the menu, then opens the panel.
        if (closer) {
            closer.closest('dialog')?.close();
        }
        if (opener) {
            const dialog = document.getElementById(opener.dataset.dialogOpen);
            if (dialog) openDialog(dialog);
        }
    });

    document.querySelectorAll('dialog').forEach((dialog) => {
        // Runs however the dialog closes: close button, link, or the Escape key.
        dialog.addEventListener('close', releaseScrollLock);
    });

    // The mobile sheet does not exist in the desktop layout (concept: lg:hidden).
    DESKTOP.addEventListener('change', () => {
        if (!DESKTOP.matches) return;
        document.querySelectorAll('dialog[open][data-close-at-desktop]').forEach((dialog) => dialog.close());
    });
}
