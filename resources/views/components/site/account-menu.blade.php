{{--
    Account menu in the site header: a white racing-helmet icon.

    Signed out: the helmet is a link to the public sign-in page (login), which
                also links to sign-up (register).
    Signed in:  the helmet opens a small panel with the user's name, their role
                (Administrator or User, from users.is_admin) and Sign out
                (the one logout route; an administrator's sign-out is also
                recorded in the activity log).

    Opening/closing is resources/js/site/account-menu.js (click, Escape, click
    outside, leaving the page). Without JavaScript the panel opens on keyboard
    focus (focus-within), so Sign out stays reachable.
--}}
@php($user = auth()->user())

@if (! $user)
    <a href="{{ route('login') }}" class="icon-button" aria-label="Sign in" title="Sign in">
        <x-site.helmet-icon />
    </a>
@else
    <div class="account-menu" data-account-menu>
        <button type="button" class="icon-button" aria-expanded="false" aria-controls="account-menu-panel"
                aria-label="Account: {{ $user->name }}" data-account-menu-toggle>
            <x-site.helmet-icon />
        </button>
        <div id="account-menu-panel" class="account-menu-panel" data-account-menu-panel>
            <p class="tech-label text-white/40">Signed in as</p>
            <p class="mt-2 truncate font-display text-2xl uppercase leading-none text-white">{{ $user->name }}</p>
            <p class="mt-2 text-[10px] uppercase tracking-[.2em] {{ $user->is_admin ? 'text-red' : 'text-white/60' }}">
                {{ $user->is_admin ? 'Administrator' : 'User' }}
            </p>
            <form method="POST" action="{{ route('logout') }}" class="mt-5 border-t border-white/10 pt-3">
                @csrf
                <button type="submit" class="account-menu-item">
                    Sign out
                    <x-icon name="arrow-right" :size="12" class="text-red" />
                </button>
            </form>
        </div>
    </div>
@endif
