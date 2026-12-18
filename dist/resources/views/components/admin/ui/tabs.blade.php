@props([
    // list of ['label' => string, 'href' => string, 'active' => bool, 'count' => ?int]
    'items' => [],
    'label' => null,
])

{{-- Segmented control of links, like the patchline switch of Game Updates --}}
<nav {{ $attributes->merge(['class' => 'inline-flex flex-wrap rounded-lg border border-slate-600 bg-slate-900/60 p-1']) }} @if($label) aria-label="{{ $label }}" @endif>
    @foreach($items as $item)
        <a href="{{ $item['href'] }}"
           @class([
               'inline-flex items-center gap-2 rounded-md px-3 py-1.5 text-sm font-medium transition-colors focus-visible:outline-2 focus-visible:outline-indigo-500',
               'bg-indigo-600 text-white' => $item['active'],
               'text-slate-300 hover:bg-slate-700 hover:text-white' => ! $item['active'],
           ])
           @if($item['active']) aria-current="page" @endif>
            {{ $item['label'] }}
            @if(isset($item['count']) && $item['count'] !== null)
                <span @class([
                    'rounded-full px-1.5 text-xs tabular-nums',
                    'bg-white/20' => $item['active'],
                    'bg-slate-700 text-slate-300' => ! $item['active'],
                ])>{{ $item['count'] }}</span>
            @endif
        </a>
    @endforeach
</nav>
