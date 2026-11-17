/**
 * Live search inside the search overlay (concept: SearchOverlay.tsx).
 *
 * Asks the server (route "search", answered by SearchController) for matching
 * vehicles and draws one row per result. With an empty box the server returns
 * the first six vehicles; otherwise up to eight matches — as in the concept.
 */

const TYPING_PAUSE_MS = 120; // wait for a short pause in typing before asking the server

export function initSearch() {
    const dialog = document.getElementById('search-dialog');
    if (!dialog) return;

    const input = dialog.querySelector('[data-search-input]');
    const results = dialog.querySelector('[data-search-results]');
    const endpoint = dialog.dataset.searchUrl;
    let pending = null; // AbortController of the request in flight
    let timer = null;

    async function runSearch() {
        // Cancel an older request so a slow answer can never overwrite a newer one.
        pending?.abort();
        pending = new AbortController();

        try {
            const response = await fetch(`${endpoint}?q=${encodeURIComponent(input.value)}`, {
                headers: { Accept: 'application/json' },
                signal: pending.signal,
            });
            if (!response.ok) return; // e.g. 422 for an over-long query: keep the current rows
            const data = await response.json();
            render(data.results);
        } catch (error) {
            if (error.name !== 'AbortError') console.error('Search failed', error);
        }
    }

    function render(items) {
        results.replaceChildren(...items.map(row));
    }

    /**
     * Builds one result row. Text is inserted with textContent, never innerHTML,
     * so data can never be interpreted as HTML (protection against XSS).
     */
    function row(item, index) {
        const link = document.createElement('a');
        link.className = 'search-row';
        link.href = item.url;
        link.dataset.dialogClose = ''; // navigating away closes the overlay

        link.append(
            textElement('span', `0${index + 1}`, 'text-red'),
            textElement('span', item.manufacturer),
            textElement('strong', item.model),
            textElement('span', 'Explore', 'ml-auto text-white'),
        );
        return link;
    }

    function textElement(tag, text, className = '') {
        const element = document.createElement(tag);
        element.textContent = text;
        if (className) element.className = className;
        return element;
    }

    // Opening: focus the input (concept behaviour) and load the results.
    dialog.addEventListener('site-dialog:open', () => {
        input.focus();
        runSearch();
    });

    input.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(runSearch, TYPING_PAUSE_MS);
    });
}
