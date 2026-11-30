@props(['href' => null, 'variant' => 'primary', 'type' => 'button'])
@php($classes = 'btn '.match ($variant) { 'secondary' => 'btn-outline-secondary', 'quiet' => 'btn-text-secondary', 'danger' => 'btn-danger', default => 'btn-primary' })
@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</button>
@endif
