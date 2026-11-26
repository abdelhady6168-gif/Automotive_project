/**
 * Conveniences for the 3D model page (resources/views/admin/models/show.blade.php).
 * Everything here is optional comfort; the server checks every request again.
 *
 *   Preview buttons    load a model into the 3D viewer (model-viewer.js,
 *                      imported only when first needed)
 *   Lighting           the environment intensity slider (0–1, default 0.5)
 *                      and its Reset button; temporary, preview only
 *   Approve gating     an Approve button is enabled only after that model
 *                      loaded successfully in the preview ("previewed" = 1)
 *   Refresh            while an optimisation is queued or running, ask the
 *                      status endpoint every few seconds and reload the page
 *                      when a run changed state
 *   Upload size        a file over the upload limit is refused before sending
 *   Profiles           choosing a profile fills the advanced controls;
 *                      changing a control switches the profile to "Custom"
 *   Framing            the grey placeholders follow the chosen preset
 *   Studio lighting    the saved reflection brightness slider shows its value
 */
const POLL_MILLISECONDS = 4000;

export function initModelPage() {
    const page = document.querySelector('[data-model-page]');
    if (!page) return;

    initPreview(page);
    initRefresh(page);
    initUploadLimit(page);
    initProfiles(page);
    initFramingPlaceholders(page);
    initFoldLinks(page);
    initBusyButtons(page);
    initLightingForm(page);
}

/**
 * Public studio lighting: while the slider moves, show the multiplier and the
 * resulting reflection strength, e.g. "1.50× · 0.63–0.75" (saved with the
 * form's Save button; nothing changes on the website until then).
 */
function initLightingForm(page) {
    const form = page.querySelector('[data-lighting-form]');
    if (!form) return;
    const slider = form.querySelector('[data-lighting-slider]');
    const value = form.querySelector('[data-lighting-value]');
    const start = Number(form.dataset.start);
    const end = Number(form.dataset.end);

    const show = () => {
        const multiplier = Number(slider.value);
        value.textContent = `${multiplier.toFixed(2)}× · ${(start * multiplier).toFixed(2)}–${(end * multiplier).toFixed(2)}`;
    };
    slider.value = slider.defaultValue; // the saved value, even if the browser remembered another position
    show();
    slider.addEventListener('input', show);
}

/**
 * A link to something inside a folded section (e.g. "Roll back or
 * unpublish", "Add a model") opens that section first.
 */
function initFoldLinks(page) {
    const open = (hash) => {
        const target = hash && hash.length > 1 ? document.getElementById(hash.slice(1)) : null;
        const details = target?.closest('details');
        if (details) details.open = true;
        return target;
    };
    page.addEventListener('click', (event) => {
        const link = event.target.closest('a[href^="#"]');
        if (link) open(link.getAttribute('href'));
    });
    open(window.location.hash)?.scrollIntoView();
}

/**
 * Double-submit protection: once a form on this page is really being sent
 * (after any "Are you sure?" question was answered with OK), its buttons
 * are disabled and may show a busy label ("Registering and validating…").
 * Registered on document after the confirmation handler, so a cancelled
 * confirmation never leaves a disabled button behind.
 */
function initBusyButtons(page) {
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (event.defaultPrevented || !page.contains(form)) return;
        window.setTimeout(() => {
            for (const button of form.querySelectorAll('button[type="submit"]')) {
                button.disabled = true;
                button.setAttribute('aria-busy', 'true');
                if (button.dataset.busyLabel) button.textContent = button.dataset.busyLabel;
            }
        }, 0);
    });
}

function initPreview(page) {
    const box = page.querySelector('[data-model-viewer]');
    if (!box) return;
    const stage = box.querySelector('[data-viewer-stage]');
    const message = box.querySelector('[data-viewer-message]');
    const label = box.querySelector('[data-viewer-label]');
    const info = box.querySelector('[data-viewer-info]');
    const resetButton = box.querySelector('[data-viewer-reset]');
    const closeButton = box.querySelector('[data-viewer-close]');
    let viewer = null;

    closeButton.addEventListener('click', () => {
        box.hidden = true;
    });

    // Approve stays disabled until the model has been previewed.
    for (const button of page.querySelectorAll('[data-approve-for]')) {
        button.disabled = true;
    }

    const setMessage = (text) => {
        message.textContent = text;
        message.hidden = text === '';
    };

    resetButton.addEventListener('click', () => viewer?.reset());

    // Lighting: environment intensity slider (temporary, this preview only).
    // The default (0.5) is the slider's value in the HTML; it is restored on
    // every page load, even if the browser remembered an earlier position.
    const slider = box.querySelector('[data-viewer-environment]');
    const sliderValue = box.querySelector('[data-viewer-environment-value]');
    const applyEnvironment = () => {
        sliderValue.textContent = Number(slider.value).toFixed(2);
        viewer?.setEnvironmentIntensity(slider.value);
    };
    slider.value = slider.defaultValue;
    applyEnvironment();
    slider.addEventListener('input', applyEnvironment);
    box.querySelector('[data-viewer-environment-reset]').addEventListener('click', () => {
        slider.value = slider.defaultValue;
        applyEnvironment();
    });

    page.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-preview]');
        if (!button) return;

        const id = button.dataset.previewId;
        // Show the preview directly under the model it belongs to.
        button.closest('[data-model-card]')?.after(box);
        box.hidden = false;
        label.textContent = button.dataset.previewLabel;
        info.textContent = ' ';
        setMessage('Loading…');
        box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        const started = performance.now();

        try {
            if (!viewer) {
                const { createModelViewer } = await import('./model-viewer');
                viewer = createModelViewer(stage, { environmentIntensity: Number(slider.value) });
            }
            const { triangles } = await viewer.show(button.dataset.preview, (fraction) => {
                setMessage(`Loading ${Math.round(fraction * 100)} %`);
            });
            setMessage('');
            resetButton.hidden = false;
            info.textContent = `Loaded and decoded in ${((performance.now() - started) / 1000).toFixed(1)} s · ${triangles.toLocaleString('en-GB')} triangles drawn`;
            box.dataset.previewed = id;

            // This model may now be approved.
            page.querySelector(`[data-previewed-for="${id}"]`)?.setAttribute('value', '1');
            const approve = page.querySelector(`[data-approve-for="${id}"]`);
            if (approve) {
                approve.disabled = false;
                approve.title = '';
            }
        } catch (error) {
            if (error?.message === 'superseded') return; // another preview was started
            setMessage('This model could not be loaded in the viewer.');
            info.textContent = String(error?.message ?? error);
            box.dataset.previewed = '';
        }
    });
}

function initRefresh(page) {
    if (!page.hasAttribute('data-pending')) return;
    const signature = page.dataset.signature;

    const check = async () => {
        try {
            const response = await fetch(page.dataset.statusUrl, { headers: { Accept: 'application/json' } });
            if (response.ok) {
                const status = await response.json();
                if (status.signature !== signature) {
                    window.location.reload();
                    return;
                }
            }
        } catch {
            // Network hiccup: try again next time.
        }
        window.setTimeout(check, POLL_MILLISECONDS);
    };
    window.setTimeout(check, POLL_MILLISECONDS);
}

function initUploadLimit(page) {
    const input = page.querySelector('input[type="file"][data-max-bytes]');
    if (!input) return;
    const error = page.querySelector('[data-upload-error]');
    const submit = page.querySelector('[data-upload-submit]');

    input.addEventListener('change', () => {
        const file = input.files[0];
        const tooLarge = file && file.size > Number(input.dataset.maxBytes);
        error.textContent = tooLarge
            ? `This file is ${(file.size / 1048576).toFixed(1)} MB, more than the upload limit of ${input.dataset.maxLabel}. Copy it into public/models and use “Register existing model” instead.`
            : '';
        error.classList.toggle('hidden', !tooLarge);
        input.setAttribute('aria-invalid', tooLarge ? 'true' : 'false');
        submit.disabled = Boolean(tooLarge);
    });
}

function initProfiles(page) {
    for (const form of page.querySelectorAll('[data-optimize-form]')) {
        const profiles = JSON.parse(form.dataset.profiles);
        const select = form.querySelector('[data-profile]');
        const settings = [...form.querySelectorAll('[data-setting]')];

        select.addEventListener('change', () => {
            const profile = profiles[select.value];
            if (!profile) return; // "Custom": keep the current values
            for (const field of settings) field.value = profile[field.dataset.setting];
        });

        for (const field of settings) {
            field.addEventListener('change', () => {
                const profile = profiles[select.value];
                const matches = profile && settings.every((input) => String(profile[input.dataset.setting]) === input.value);
                if (!matches) select.value = 'custom';
            });
        }
    }
}

function initFramingPlaceholders(page) {
    const form = page.querySelector('[data-framing-form]');
    if (!form) return;
    const presets = JSON.parse(form.dataset.presets);
    const select = form.querySelector('[data-preset]');

    select.addEventListener('change', () => {
        const values = presets[select.value];
        if (!values) return;
        for (const field of form.querySelectorAll('[data-framing-field]')) {
            field.placeholder = values[field.dataset.framingField];
        }
    });
}
