@props([
    'title',
    'subtitle' => null,
])

{{-- Page title of an admin tool, with optional controls (tabs, buttons) on the right --}}
<header {{ $attributes->merge(['class' => 'flex flex-wrap items-end justify-between gap-6 pt-8 pb-6']) }}>
    <div>
        <h1 class="text-3xl font-semibold">{{ $title }}</h1>
        @if($subtitle)
            <p class="mt-1 text-slate-400">{{ $subtitle }}</p>
        @endif
    </div>

    @isset($actions)
        <div class="flex flex-wrap items-center gap-x-6 gap-y-3">
            {{ $actions }}
        </div>
    @endisset
</header>
