{{--
    Fades its content in as it scrolls into view (concept: components/editorial/Reveal.tsx).
    $delay is in seconds, as in the concept. Behaviour lives in resources/js/site/reveal.js.

    <x-reveal :delay="0.12" class="lg:pb-3"> ... </x-reveal>
--}}
@props(['delay' => 0])

<div data-reveal @if ($delay) style="--reveal-delay: {{ (int) round($delay * 1000) }}ms" @endif {{ $attributes }}>
    {{ $slot }}
</div>
