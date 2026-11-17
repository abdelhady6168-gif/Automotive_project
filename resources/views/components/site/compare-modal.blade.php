{{--
    Compare placeholder (concept: the compareOpen panel in src/app/RootLayout.tsx).
    The full comparison system is a later feature; this reproduces the concept's panel.
--}}
<dialog id="compare-dialog" class="site-dialog" aria-label="Comparison preview">
    <div class="grid h-full place-items-center bg-black/80 p-5">
        <div class="max-w-xl border border-border bg-[#141414] p-8 md:p-12">
            <div class="tech-label text-red">Archive expansion</div>
            <h2 class="mt-6 font-display text-5xl uppercase leading-[.9]">
                Comparison,
                <br>
                engineered clearly.
            </h2>
            <p class="mt-6 leading-7 text-muted">
                The complete comparison system arrives when each specification has
                passed the same source audit as the exhibition.
            </p>
            <button type="button" class="text-link mt-9" data-dialog-close>
                Return to exhibition
            </button>
        </div>
    </div>
</dialog>
