@props([
    'variant' => 'secondary',
    'href' => null,
    'type' => 'submit',
    'size' => 'md',
])

@php
    $base = 'inline-flex items-center justify-center gap-2 rounded-md font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 disabled:cursor-not-allowed disabled:opacity-50';
    $sizes = match ($size) {
        'sm' => 'h-8 px-3 text-sm',
        default => 'h-10 px-4 text-sm',
    };
    $variants = match ($variant) {
        'primary' => 'bg-indigo-600 text-white hover:bg-indigo-500 focus-visible:outline-indigo-500',
        'success' => 'bg-green-600 text-white hover:bg-green-500 focus-visible:outline-green-500',
        'danger' => 'bg-rose-600 text-white hover:bg-rose-500 focus-visible:outline-rose-500',
        'ghost' => 'text-slate-300 hover:bg-slate-700 hover:text-white focus-visible:outline-indigo-500',
        default => 'border border-slate-600 bg-slate-900/50 text-slate-200 hover:bg-slate-700 hover:text-white focus-visible:outline-indigo-500',
    };
    $classes = "$base $sizes $variants";
@endphp

@if($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</button>
@endif
