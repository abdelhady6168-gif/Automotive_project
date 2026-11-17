{{--
    "AUTOMOTIVE." with the red full stop.
    Renders the same element type the concept uses in each place:
      header  <a href> (link home) · footer <div> · mobile sheet <span>
--}}
@props(['href' => null, 'as' => 'span'])

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => 'wordmark']) }}>Automotive<span class="text-red">.</span></a>
@else
    <{{ $as }} {{ $attributes->merge(['class' => 'wordmark']) }}>Automotive<span class="text-red">.</span></{{ $as }}>
@endif
