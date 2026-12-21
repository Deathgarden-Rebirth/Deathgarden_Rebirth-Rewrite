@props([
    'tone' => 'slate',
    'dot' => true,
])

@php
    [$background, $text, $dotColor] = match ($tone) {
        'green' => ['bg-green-500/15', 'text-green-400', 'bg-green-400'],
        'rose' => ['bg-rose-500/15', 'text-rose-300', 'bg-rose-400'],
        'amber' => ['bg-amber-500/15', 'text-amber-300', 'bg-amber-400'],
        'indigo' => ['bg-indigo-500/15', 'text-indigo-300', 'bg-indigo-400'],
        'sky' => ['bg-sky-500/15', 'text-sky-300', 'bg-sky-400'],
        'purple' => ['bg-purple-500/15', 'text-purple-300', 'bg-purple-400'],
        default => ['bg-slate-500/20', 'text-slate-300', 'bg-slate-400'],
    };
@endphp

{{-- Small status label --}}
<span {{ $attributes->merge(['class' => "inline-flex items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 py-0.5 text-sm font-medium $background $text"]) }}>
    @if($dot)
        <span class="size-1.5 rounded-full {{ $dotColor }}"></span>
    @endif
    {{ $slot }}
</span>
