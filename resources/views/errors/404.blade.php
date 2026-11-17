{{--
    Branded "not found" page (concept: src/pages/NotFoundPage.tsx).
    Laravel uses this view automatically for every 404 response.
--}}
<x-layouts.app>
    <section class="page-shell flex min-h-[80svh] items-center pt-24">
        <div>
            <p class="tech-label text-red">404 / Route not found</p>
            <h1 class="display-title mt-7">
                Road
                <br>
                closed.
            </h1>
            <p class="mt-8 max-w-md text-sm leading-7 text-muted">
                This chapter has not entered the exhibition.
            </p>
            <a class="text-link mt-8" href="{{ route('home') }}">Return home</a>
        </div>
    </section>
</x-layouts.app>
