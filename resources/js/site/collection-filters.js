/**
 * Live filtering for the category pages and the vehicle directory
 * (concept: the filter bars in CategoryPage.tsx and VehicleDirectoryPage.tsx).
 *
 * The filter bar is an ordinary GET <form>; this script only improves it:
 *  1. As you type or pick an option, the form's values become a URL such as
 *     /categories/sports?q=bmw&sort=power, which is pushed onto the browser
 *     history (the address bar updates, and Back/Forward step through it).
 *  2. That URL is requested in the background with the header X-Fragment.
 *     Laravel (CategoryController or VehicleController) then returns only the
 *     HTML inside @fragment('vehicle-results'), which replaces the current results.
 *
 * All filtering happens on the server, in VehicleService. Without JavaScript
 * the same form simply reloads the page.
 *
 * Markup hooks (pages/category/collection.blade.php, pages/vehicle-directory/archive.blade.php):
 *   [data-collection-filters]  the <form>
 *   [data-collection-results]  the element whose content is replaced
 *   [data-filter-reset]        "Reset filters" / "Reset the collection|archive" links
 */

// Values that mean "no filter", left out of the URL as in the concept.
// A form only has some of these fields: the directory has a Category filter,
// a category page does not (its URL already decides the category).
const DEFAULTS = { q: '', category: '', maker: '', sort: 'collection' };

// While typing, wait for this short pause before asking the server, so fast
// typing sends one request instead of one per letter (same as search.js).
const TYPING_PAUSE_MS = 120;

export function initCollectionFilters() {
    const form = document.querySelector('[data-collection-filters]');
    const results = document.querySelector('[data-collection-results]');
    if (!form || !results) return;

    let pending = null; // AbortController of the request in flight
    let typingTimer = null;

    /**
     * The form's current choices as a URL, without default values. It starts
     * from the current address, so parameters keep their order and new ones
     * are added at the end, as in the concept (?q=bmw&sort=power&maker=dodge).
     */
    function urlFromForm() {
        const url = new URL(location.href);
        for (const [name, value] of new FormData(form)) {
            if (value === DEFAULTS[name]) url.searchParams.delete(name);
            else url.searchParams.set(name, value);
        }
        return url;
    }

    /** Puts the URL's choices back into the form (used by Back/Forward and Reset). */
    function fillFormFrom(url) {
        for (const [name, fallback] of Object.entries(DEFAULTS)) {
            const field = form.elements[name];
            if (!field) continue; // e.g. no Category filter on a category page
            field.value = url.searchParams.get(name) ?? fallback;
        }
    }

    /** Fetches the results for `url` and swaps them in. */
    async function showResults(url) {
        // Cancel an older request so a slow answer can never overwrite a newer one.
        pending?.abort();
        pending = new AbortController();

        try {
            const response = await fetch(url, {
                headers: {
                    'X-Fragment': 'vehicle-results',
                    // Asking for JSON makes Laravel answer a failed validation
                    // (e.g. search text over 100 characters) with a 422 status
                    // instead of a redirect; the current results then stay.
                    Accept: 'application/json',
                },
                // Don't store this partial page in the browser cache under the
                // page's own URL (Back must show the full page, not a fragment).
                cache: 'no-store',
                signal: pending.signal,
            });
            if (!response.ok) return;

            // Safe to insert as HTML: it is Laravel's own Blade output, in which
            // every database value has already been escaped by {{ }}.
            results.innerHTML = await response.text();
        } catch (error) {
            if (error.name !== 'AbortError') console.error('Filtering failed', error);
        }
    }

    /**
     * A filter changed: record it in the history straight away (the address
     * bar follows every keystroke, like the concept), then update the results,
     * after a short pause when the change came from typing.
     */
    function applyFilters({ typing = false } = {}) {
        const url = urlFromForm();
        history.pushState(null, '', url);

        clearTimeout(typingTimer);
        if (typing) typingTimer = setTimeout(() => showResults(url), TYPING_PAUSE_MS);
        else showResults(url);
    }

    form.addEventListener('input', (event) => {
        if (event.target.name === 'q') applyFilters({ typing: true });
    });
    form.addEventListener('change', (event) => {
        if (event.target.tagName === 'SELECT') applyFilters();
    });

    // Enter in the search box would submit the form and reload the page.
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        applyFilters();
    });

    // "Reset filters" / "Reset the collection" are links (they work without
    // JavaScript too). Here they clear the form instead of reloading.
    results.addEventListener('click', (event) => {
        if (!event.target.closest('[data-filter-reset]')) return;
        event.preventDefault();
        fillFormFrom(new URL(form.action));
        applyFilters();
    });

    // Back/Forward between filter states: restore the form and its results.
    window.addEventListener('popstate', () => {
        clearTimeout(typingTimer); // forget a search that was still waiting to be sent
        const url = new URL(location.href);
        fillFormFrom(url);
        showResults(url);
    });
}
