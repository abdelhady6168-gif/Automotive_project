{{--
    The one sign-in page, for administrators and website users alike
    (UserLoginController::create, POST to ::store). After signing in,
    administrators go to the Admin Panel and everyone else to the homepage.
--}}
<x-layouts.admin title="Sign in" :sidebar="false" brand="Automotive">
    <section class="relative grid min-h-screen place-items-center overflow-hidden bg-black px-5 py-16">
        <div class="absolute inset-0 opacity-60 [background:radial-gradient(circle_at_68%_45%,#321010_0%,#0a0a0a_28%,#000_67%)]"></div>
        <div class="absolute inset-x-0 bottom-[22%] h-px bg-gradient-to-r from-transparent via-red/70 to-transparent"></div>

        <div class="relative w-full max-w-md">
            <x-site.wordmark :href="route('home')" />

            <p class="tech-label mt-16 text-red">Exhibition / Members</p>
            <h1 class="mt-5 font-display text-6xl font-semibold uppercase leading-[.85] md:text-7xl">Sign in.</h1>
            <p class="mt-5 text-sm leading-7 text-muted">Welcome back to the exhibition.</p>

            <form method="POST" action="{{ route('login.store') }}" class="mt-10 space-y-7">
                @csrf

                <div>
                    <label for="email" class="tech-label text-muted">Email</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}"
                           class="admin-field" autocomplete="username" required autofocus
                           @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                    @error('email')
                        <p id="email-error" class="admin-error" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password" class="tech-label text-muted">Password</label>
                    <input id="password" name="password" type="password"
                           class="admin-field" autocomplete="current-password" required
                           @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
                    @error('password')
                        <p id="password-error" class="admin-error" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <label class="flex items-center gap-3 text-xs text-muted">
                    <input type="checkbox" name="remember" value="1" class="size-4 accent-red" @checked(old('remember'))>
                    Keep me signed in on this computer
                </label>

                <button type="submit" class="admin-button w-full">Sign in</button>
            </form>

            <p class="mt-8 text-sm text-muted">
                New here? <a href="{{ route('register') }}" class="text-white underline decoration-red underline-offset-4">Create an account</a>
            </p>
            <a href="{{ route('home') }}" class="text-link mt-12">Return to the exhibition</a>
        </div>
    </section>
</x-layouts.admin>
