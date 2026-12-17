@props([
    'variant' => 'emerald',
    'size' => 'md',
    'href' => null,
    'type' => 'button',
    'disabled' => false,
    'loading' => false,
])
@php
    $variants = ['gold', 'emerald', 'burgundy', 'outline-gold', 'outline-burgundy', 'secondary', 'danger', 'ghost', 'icon'];
    $sizes = ['xs', 'sm', 'md', 'lg', 'full'];
    $variant = in_array($variant, $variants, true) ? $variant : 'emerald';
    $size = in_array($size, $sizes, true) ? $size : 'md';
    $classes = 'baham-button baham-interactive baham-button--'.$variant.' baham-button--'.$size.($loading ? ' is-loading' : '');
@endphp
@if($href)
    <a {{ $attributes->class($classes) }} href="{{ $disabled ? '#' : $href }}" @if($disabled) aria-disabled="true" tabindex="-1" @endif @if($loading) aria-busy="true" @endif>{{ $slot }}</a>
@else
    <button {{ $attributes->class($classes) }} type="{{ $type }}" @disabled($disabled || $loading) @if($loading) aria-busy="true" @endif>{{ $slot }}</button>
@endif
