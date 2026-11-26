{{--
    The 3D preview (resources/js/admin/model-viewer.js). Hidden until
    "Preview" is clicked on a model; the page script then shows it directly
    under that model. It uses the same loader as the public pages (Meshopt
    and Draco included). Drag to rotate, scroll to zoom. Switching between
    an original and its optimised copy keeps the camera, so both can be
    compared from the same angle.
    Part of admin/models/show.blade.php.
--}}
<section class="admin-panel mt-6" aria-label="3D preview" data-model-viewer hidden>
    <div class="flex flex-wrap items-baseline justify-between gap-4 border-b border-border px-6 py-4">
        <p class="text-sm">
            <span class="tech-label text-muted">Preview</span>
            <span class="ml-2" data-viewer-label></span>
        </p>
        <span class="flex items-baseline gap-5">
            <button type="button" class="admin-action" data-viewer-reset hidden>Reset view</button>
            <button type="button" class="admin-action" data-viewer-close>Close preview</button>
        </span>
    </div>
    <div class="admin-viewer" data-viewer-stage>
        <p class="admin-viewer-message" data-viewer-message>Loading…</p>
    </div>
    {{--
        Lighting: the strength of the preview's reflection environment
        (scene.environmentIntensity). Temporary and only for this preview:
        nothing is saved, and the public pages are not affected. It starts
        at 0.5 on every page load and stays as set while switching between
        models, so they can be compared under the same light.
    --}}
    <div class="flex flex-wrap items-center gap-x-5 gap-y-3 border-t border-border px-6 py-3" data-viewer-lighting>
        <span class="tech-label text-muted">Lighting</span>
        <label for="viewer-environment" class="text-xs text-white/70">Environment intensity</label>
        <input id="viewer-environment" type="range" min="0" max="1" step="0.05" value="0.5" autocomplete="off"
               class="admin-range w-48" data-viewer-environment aria-describedby="viewer-environment-value">
        <output id="viewer-environment-value" for="viewer-environment" class="w-10 font-mono text-xs text-white" data-viewer-environment-value>0.50</output>
        <button type="button" class="admin-action" data-viewer-environment-reset>Reset</button>
    </div>
    <p class="tech-label border-t border-border px-6 py-3 text-white/40" data-viewer-info aria-live="polite">Drag to rotate · scroll to zoom · right-drag to pan</p>
</section>
<noscript>
    <p class="admin-hint">The 3D preview needs JavaScript. Approving a model requires a successful preview.</p>
</noscript>
