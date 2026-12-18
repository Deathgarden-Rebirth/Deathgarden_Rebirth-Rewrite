@props([
    'user' => null,
    'userId' => null,
    'link' => true,
])

@php
    /** @var ?\App\Models\User\User $user */
    $id = $user?->id ?? $userId;
    $name = $user?->last_known_username ?? $id ?? 'Unknown';
@endphp

{{-- Avatar and name of a player, linking to the player page --}}
@if($link && $id)
    <a href="{{ route('user.details', ['user' => $id]) }}" {{ $attributes->merge(['class' => 'inline-flex min-w-0 items-center gap-2 hover:underline']) }}>
@else
    <span {{ $attributes->merge(['class' => 'inline-flex min-w-0 items-center gap-2']) }}>
@endif
    @if($user?->avatar_small)
        <img src="{{ $user->avatar_small }}" alt="" class="size-7 shrink-0 rounded-md" loading="lazy">
    @else
        <span class="grid size-7 shrink-0 place-items-center rounded-md bg-slate-700 text-xs text-slate-300">{{ mb_strtoupper(mb_substr($name, 0, 1)) }}</span>
    @endif
    <span class="truncate">{{ $name }}</span>
@if($link && $id)
    </a>
@else
    </span>
@endif
