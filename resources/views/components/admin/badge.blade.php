@props(['tone' => 'neutral'])
@php($color = match ($tone) { 'success' => 'success', 'warning' => 'warning', 'danger' => 'danger', 'navy' => 'primary', default => 'secondary' })
<span {{ $attributes->merge(['class' => 'badge bg-label-'.$color]) }}>{{ $slot }}</span>
