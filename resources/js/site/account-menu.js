/**
 * The account menu behind the helmet icon in the site header
 * (resources/views/components/site/account-menu.blade.php).
 *
 *   click the helmet     open / close the panel (aria-expanded follows)
 *   Escape               close it and return focus to the helmet
 *   click outside        close it
 *   Tab out of it        close it
 *   leaving the page     close it (also when the page comes back from the
 *                        browser's back/forward cache)
 *
 * Signed-out visitors get a plain link to the sign-in page instead, so there
 * is nothing to do for them.
 */
export function initAccountMenu() {
    const menu = document.querySelector('[data-account-menu]');
    if (!menu) return;
    const toggle = menu.querySelector('[data-account-menu-toggle]');

    const setOpen = (open) => {
        menu.toggleAttribute('data-open', open);
        toggle.setAttribute('aria-expanded', String(open));
    };

    toggle.addEventListener('click', () => setOpen(!menu.hasAttribute('data-open')));

    document.addEventListener('click', (event) => {
        if (!menu.contains(event.target)) setOpen(false);
    });

    menu.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && menu.hasAttribute('data-open')) {
            setOpen(false);
            toggle.focus();
        }
    });

    menu.addEventListener('focusout', (event) => {
        if (event.relatedTarget && !menu.contains(event.relatedTarget)) setOpen(false);
    });

    window.addEventListener('pagehide', () => setOpen(false));
    window.addEventListener('pageshow', () => setOpen(false));
}
