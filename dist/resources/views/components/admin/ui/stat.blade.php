@props([
    'label',
    'value' => null,
    'hint' => null,
    'tone' => null,
])

@php
    $valueColor = match ($tone) {
        'green' => 'text-green-400',
        'rose' => 'text-rose-300',
        'amber' => 'text-amber-300',
        'indigo' => 'text-indigo-300',
        'sky' => 'text-sky-300',
        default => 'text-white',
    };
@endphp

{{-- One number or value with a small uppercase label --}}
<div {{ $attributes->merge(['class' => 'rounded-lg border border-slate-600 bg-slate-900/50 px-4 py-3']) }}>
    <dt class="text-xs uppercase tracking-wide text-slate-400">{{ $label }}</dt>
    <dd class="mt-0.5 text-2xl font-semibold leading-tight tabular-nums {{ $valueColor }}">{{ $value ?? $slot }}</dd>
    @if($hint)
        <dd class="mt-0.5 text-sm text-slate-400">{{ $hint }}</dd>
    @endif
</div>
