{{--
    Public sign-up (RegisterController::create, POST to ::store). The same
    page design as the sign-in page (auth/login.blade.php): the Jesko
    hero's dark red glow and red rule. old() puts the typed name and email
    back after an error; passwords are never sent back.
--}}
<x-layouts.admin title="Create account" :sidebar="false" brand="Automotive">
    <section class="relative grid min-h-screen place-items-center overflow-hidden bg-black px-5 py-16">
        <div class="absolute inset-0 opacity-60 [background:radial-gradient(circle_at_68%_45%,#321010_0%,#0a0a0a_28%,#000_67%)]"></div>
        <div class="absolute inset-x-0 bottom-[22%] h-px bg-gradient-to-r from-transparent via-red/70 to-transparent"></div>

        <div class="relative w-full max-w-md">
            <x-site.wordmark :href="route('home')" />

            <p class="tech-label mt-16 text-red">Exhibition / Membership</p>
            <h1 class="mt-5 font-display text-6xl font-semibold uppercase leading-[.85] md:text-7xl">Sign up.</h1>
            <p class="mt-5 text-sm leading-7 text-muted">Create an account to sign in to the exhibition.</p>

            <form method="POST" action="{{ route('register.store') }}" class="mt-10 space-y-7" novalidate>
                @csrf

                <div>
                    <label for="name" class="tech-label text-muted">Full name</label>
                    <input id="name" name="name" type="text" value="{{ old('name') }}"
                           class="admin-field" autocomplete="name" required autofocus maxlength="255"
                           @error('name') aria-invalid="true" aria-describedby="name-error" @enderror>
                    @error('name')
                        <p id="name-error" class="admin-error" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="email" class="tech-label text-muted">Email address</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}"
                           class="admin-field" autocomplete="email" required maxlength="255"
                           @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                    @error('email')
                        <p id="email-error" class="admin-error" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password" class="tech-label text-muted">Password</label>
                    <input id="password" name="password" type="password"
                           class="admin-field" autocomplete="new-password" required
                           aria-describedby="password-hint @error('password') password-error @enderror"
                           @error('password') aria-invalid="true" @enderror>
                    <p id="password-hint" class="admin-hint">At least 8 characters, with upper and lower case letters and a number.</p>
                    @error('password')
                        <p id="password-error" class="admin-error" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password_confirmation" class="tech-label text-muted">Confirm password</label>
                    <input id="password_confirmation" name="password_confirmation" type="password"
                           class="admin-field" autocomplete="new-password" required>
                </div>

                <button type="submit" class="admin-button w-full">Create account</button>
            </form>

            <p class="mt-8 text-sm text-muted">
                Already have an account? <a href="{{ route('login') }}" class="text-white underline decoration-red underline-offset-4">Sign in</a>
            </p>
            <a href="{{ route('home') }}" class="text-link mt-12">Return to the exhibition</a>
        </div>
    </section>
</x-layouts.admin>
