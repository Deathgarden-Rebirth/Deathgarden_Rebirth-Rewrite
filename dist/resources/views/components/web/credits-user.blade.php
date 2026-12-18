@php
    /**
     * @var ?\App\Models\User\User $user
     * @var int $userSteamId
     * @var string $headline
     * @var ?string $usernameOverride
     * @var ?string $avatarOverride
     */

    $name = $usernameOverride ?? $user?->last_known_username ?? 'Unknown';
    $avatar = $avatarOverride ?? $user?->avatar_medium;
@endphp

<div {{ $attributes->merge(['class' => 'group flex gap-4 items-start h-full p-5 rounded-lg bg-gray-900 border border-gray-800 transition-colors duration-200 hover:border-web-main/70']) }}>
    @if($avatar)
        <img src="{{ $avatar }}" alt="Avatar of {{ $name }}" loading="lazy"
             class="size-16 min-w-16 rounded-full object-cover ring-2 ring-gray-700 transition-shadow duration-200 group-hover:ring-web-main">
    @else
        <div class="size-16 min-w-16 rounded-full ring-2 ring-gray-700 bg-gray-800 flex items-center justify-center text-2xl font-bold text-gray-300 transition-shadow duration-200 group-hover:ring-web-main">
            {{ mb_strtoupper(mb_substr($name, 0, 1)) }}
        </div>
    @endif
    <div class="min-w-0">
        <div class="text-xl font-bold leading-tight break-words">{{ $name }}</div>
        <div class="mt-1 text-sm font-semibold uppercase tracking-wider text-red-400">{{ $headline }}</div>
        @if(trim($slot) !== '')
            <p class="mt-2 text-base text-gray-300">{{ $slot }}</p>
        @endif
    </div>
</div>
