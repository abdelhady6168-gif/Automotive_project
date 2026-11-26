{{--
    A white full-face racing helmet with a dark visor (side view), drawn for
    this site. The outline uses currentColor, so it turns red on hover like
    the other header icons; the shell stays white.
--}}
@props(['size' => 22])

<svg {{ $attributes->merge(['class' => 'helmet-icon']) }} width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24"
     fill="none" stroke="currentColor" stroke-width="1.1" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true" focusable="false">
    {{-- Shell --}}
    <path d="M3.2 15.2C3.2 9 7.4 4.6 13.1 4.6c4.9 0 8 3.4 8 7.9v3.6c0 1.6-1.1 2.8-2.7 2.8H6.4c-1.8 0-3.2-1.4-3.2-3.2z" fill="#f1f1ed" />
    {{-- Visor --}}
    <path d="M11.2 9.2h9.5c.3.9.4 1.9.4 3v1.7H13c-1 0-1.8-.8-1.8-1.8z" fill="#0c0c0c" />
    {{-- Visor reflection, chin vents and neck line --}}
    <path d="M13.4 10.6h5.2" stroke="#6b6b6b" stroke-width=".8" />
    <path d="M17.2 16.2h2.6M17.7 17.4h2" stroke-width=".8" />
    <path d="M6.2 18.9c.2-1.6 1.3-2.6 3-2.6h4.4" stroke-width=".8" />
</svg>
