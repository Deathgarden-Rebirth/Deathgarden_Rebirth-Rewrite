@props([
    'title' => null,
    'description' => null,
])

{{-- A card of an admin tool page --}}
<section {{ $attributes->merge(['class' => 'rounded-xl border border-slate-500 bg-slate-800 p-4 md:p-6']) }}>
    @if($title || isset($actions))
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                @if($title)
                    <h2 class="headline">{{ $title }}</h2>
                @endif
                @if($description)
                    <p class="mt-3 text-sm text-slate-400">{{ $description }}</p>
                @endif
            </div>
            @isset($actions)
                <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
            @endisset
        </div>
    @endif

    {{ $slot }}
</section>
