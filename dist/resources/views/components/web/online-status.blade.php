@php
    /**
     * Live player counts: in game (heartbeat in the last 75 s), in queue (both sides) and in a match.
     * Rendered server-side, then refreshed every 30 s from the same endpoint the game uses.
     */
    $counts = \App\Http\Controllers\Api\StatisticsController::onlineCounts();
    $initial = [
        'online' => $counts['onlinePlayers'],
        'queue' => $counts['queuedRunners'] + $counts['queuedHunters'],
        'match' => $counts['inGamePlayers'],
    ];
@endphp

<section {{ $attributes->merge(['class' => 'w-full']) }}
         aria-label="Players online"
         x-data="{
            ...@js($initial),
            async refresh() {
                try {
                    const r = await fetch(@js(route('api.online-players')), { headers: { Accept: 'application/json' } });
                    if (!r.ok) return;
                    const d = await r.json();
                    this.online = d.onlinePlayers ?? this.online;
                    this.queue = (d.queuedRunners ?? 0) + (d.queuedHunters ?? 0);
                    this.match = d.inGamePlayers ?? this.match;
                } catch (e) {}
            },
            init() { setInterval(() => this.refresh(), 30000); }
         }">
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div class="flex items-center gap-4 p-4 rounded-lg bg-gray-900 border border-gray-800">
            <span class="relative flex size-3">
                <span class="absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-60 animate-ping"></span>
                <span class="relative inline-flex size-3 rounded-full bg-emerald-400"></span>
            </span>
            <div>
                <div class="text-3xl font-bold leading-none" x-text="online">{{ $initial['online'] }}</div>
                <div class="mt-1 text-sm font-semibold uppercase tracking-wider text-gray-400">Online in game</div>
            </div>
        </div>
        <div class="flex items-center gap-4 p-4 rounded-lg bg-gray-900 border border-gray-800">
            <span class="inline-flex size-3 rounded-full bg-amber-400"></span>
            <div>
                <div class="text-3xl font-bold leading-none" x-text="queue">{{ $initial['queue'] }}</div>
                <div class="mt-1 text-sm font-semibold uppercase tracking-wider text-gray-400">In queue</div>
            </div>
        </div>
        <div class="flex items-center gap-4 p-4 rounded-lg bg-gray-900 border border-gray-800">
            <span class="inline-flex size-3 rounded-full bg-web-main"></span>
            <div>
                <div class="text-3xl font-bold leading-none" x-text="match">{{ $initial['match'] }}</div>
                <div class="mt-1 text-sm font-semibold uppercase tracking-wider text-gray-400">In a match</div>
            </div>
        </div>
    </div>
</section>
