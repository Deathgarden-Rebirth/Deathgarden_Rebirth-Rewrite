@php
    /**
     * @var string $query
     * @var \Illuminate\Support\Collection<int, \App\Models\User\User> $results
     * @var int $minLength
     */
@endphp

<x-layouts.web>
    <div class="container mx-auto py-8 2xl:px-48">
        <x-web.headline class="w-full">
            Players
        </x-web.headline>

        <x-web.online-status class="mt-2"/>

        <h2 class="text-2xl font-semibold mt-10 mb-4">Look up a player</h2>
        <form method="GET" action="{{ route('players.index') }}" class="flex flex-col sm:flex-row gap-3" role="search">
            <label for="player-search" class="sr-only">Player name or SteamID64</label>
            <div class="input-global-text">
                <input id="player-search" type="search" name="q" value="{{ $query }}" minlength="{{ $minLength }}" maxlength="64"
                       placeholder="Player name or SteamID64" autocomplete="off">
            </div>
            <x-inputs.button class="px-6! bg-web-main! border-web-main! hover:brightness-110">
                <span class="font-bold">Search</span>
            </x-inputs.button>
        </form>
        <p class="mt-2 text-sm text-gray-400">
            Only players who made their career profile public can be found.
            @auth
                <a href="{{ route('career.mine') }}" class="weblink">Open your own career profile</a> to change who can see yours.
            @else
                Log in with Steam to see your own profile and decide if others may view it.
            @endauth
        </p>

        @if(mb_strlen($query) >= $minLength)
            <div class="mt-8">
                @if($results->isEmpty())
                    <p class="text-gray-300">No public career profile matches “{{ $query }}”.</p>
                @else
                    <p class="mb-4 text-sm text-gray-400">{{ $results->count() }} {{ \Illuminate\Support\Str::plural('player', $results->count()) }} found</p>
                    <ul class="grid grid-cols-1 lg:grid-cols-2 2xl:grid-cols-3 gap-4">
                        @foreach($results as $player)
                            <li>
                                <a href="{{ route('players.show', $player) }}"
                                   class="group flex items-center gap-4 p-4 rounded-lg bg-gray-900 border border-gray-800 transition-colors duration-200 hover:border-web-main/70">
                                    @if($player->avatar_medium)
                                        <img src="{{ $player->avatar_medium }}" alt="" loading="lazy"
                                             class="size-14 min-w-14 rounded-full object-cover ring-2 ring-gray-700 group-hover:ring-web-main">
                                    @else
                                        <span class="size-14 min-w-14 rounded-full ring-2 ring-gray-700 bg-gray-800 flex items-center justify-center text-xl font-bold text-gray-300">
                                            {{ mb_strtoupper(mb_substr($player->last_known_username ?? '?', 0, 1)) }}
                                        </span>
                                    @endif
                                    <span class="min-w-0">
                                        <span class="block text-lg font-bold break-words">{{ $player->last_known_username ?? 'Unknown' }}</span>
                                        <span class="block text-sm font-semibold uppercase tracking-wider text-red-400">View career</span>
                                    </span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @elseif($query !== '')
            <p class="mt-8 text-gray-300">Please enter at least {{ $minLength }} characters.</p>
        @endif
    </div>
</x-layouts.web>
