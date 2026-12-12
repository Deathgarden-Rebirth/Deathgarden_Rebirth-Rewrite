@props([
    'routeName' => null,
    'href' => null,
])

@php
    /** @var \Illuminate\View\ComponentAttributeBag $attributes */

    $isActive = $routeName !== null && Route::getCurrentRoute()?->getName() === $routeName;
@endphp

<a href="{{ $href ?? route($routeName) }}">
    <div {{ $attributes->merge(['class' => "px-2 py-1 hover:outline-1 hover:outline-slate-600 hover:bg-slate-700 rounded-sm " . ($isActive ? 'bg-web-main' : '')]) }} >
        {{ $slot }}
    </div>
</a>
