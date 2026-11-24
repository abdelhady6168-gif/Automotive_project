{{--
    403 Forbidden: shown when a signed-in user who is not an administrator
    opens an /admin page (App\Http\Middleware\EnsureUserIsAdmin).
    Laravel picks this file automatically for every 403 response.
--}}
<x-layouts.admin title="Access denied" :sidebar="false">
    <section class="relative grid min-h-screen place-items-center overflow-hidden bg-black px-5 py-16">
        <div class="absolute inset-0 opacity-60 [background:radial-gradient(circle_at_68%_45%,#321010_0%,#0a0a0a_28%,#000_67%)]"></div>
        <div class="relative w-full max-w-md">
            <x-site.wordmark :href="route('home')" />
            <p class="tech-label mt-16 text-red">403 / Access denied</p>
            <h1 class="mt-5 font-display text-6xl font-semibold uppercase leading-[.85] md:text-7xl">Restricted area.</h1>
            <p class="mt-5 text-sm leading-7 text-muted">This part of the exhibition is reserved for its administrator.</p>
            <a href="{{ route('home') }}" class="text-link mt-10">Return home</a>
        </div>
    </section>
</x-layouts.admin>
