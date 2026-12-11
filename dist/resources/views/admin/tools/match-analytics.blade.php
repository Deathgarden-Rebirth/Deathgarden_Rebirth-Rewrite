@php
    use App\Classes\Analytics\MatchAnalyticsQueries;
    use App\Models\Admin\Analytics\AnalyticsEvent;

    $kpis = $summary['kpis'];
    $percent = fn (?float $value) => $value === null ? '–' : number_format($value, 1).'%';
    $minutes = fn (int $seconds) => $seconds > 0 ? sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60) : '–';
@endphp

@pushonce('head')
    @vite(['resources/js/admin/tools/match-analytics.js'])
@endpushonce

<x-layouts.admin>
    <div class="w-full p-2 md:px-16 bg-inherit">
        <div class="container mx-auto flex flex-col gap-6 my-6">

            <form method="get" action="{{ route(\App\Http\Controllers\Web\Admin\Tools\MatchAnalyticsController::class) }}"
                  class="flex flex-wrap items-center justify-between gap-4">
                <span class="headline">Match Analytics</span>
                <div class="flex items-center gap-3">
                    <label for="days">Period</label>
                    <select id="days" name="days" onchange="this.form.submit()"
                            class="rounded-md bg-slate-200 dark:bg-slate-700 border border-slate-500 px-3 py-1">
                        @foreach(MatchAnalyticsQueries::PERIODS as $value => $label)
                            <option value="{{ $value }}" @selected($days === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <span class="text-sm text-slate-400">Updated {{ $summary['generatedAt'] }}</span>
                </div>
            </form>

            <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
                @foreach([
                    ['Matches', number_format($kpis['matches'])],
                    ['Hunter win rate', $percent($kpis['hunterWinRate'])],
                    ['Scavenger escape rate', $percent($kpis['escapeRate'])],
                    ['Average match length', $minutes($kpis['averageLength'])],
                    ['Matches with full stats', number_format($kpis['analyticsMatches'])],
                ] as [$label, $value])
                    <div class="bg-slate-300 dark:bg-slate-800 border dark:border-slate-500 rounded-xl p-4 text-center">
                        <div class="text-sm text-slate-500 dark:text-slate-400">{{ $label }}</div>
                        <div class="text-3xl font-bold mt-1">{{ $value }}</div>
                    </div>
                @endforeach
            </div>

            @php
                $cards = [
                    ['matches-per-day', 'Matches per day', 'Bars: matches. Line: Hunter win rate.', 'lg:col-span-2'],
                    ['hunters', 'Hunter win rate', 'Share of matches where the Hunters were the dominant faction.', ''],
                    ['runners', 'Scavenger escape rate', 'Share of Scavengers that escaped.', ''],
                    ['hunter-perks', 'Hunter perks', 'Pick rate and win rate per perk.', ''],
                    ['runner-perks', 'Scavenger perks', 'Pick rate and escape rate per perk.', ''],
                    ['hunter-powers', 'Hunter powers', 'Pick rate and win rate per power.', ''],
                    ['runner-powers', 'Scavenger powers', 'Pick rate and escape rate per power.', ''],
                    ['weapons', 'Weapon accuracy', 'Character hits per shot. Bows can hit several targets per shot, so this can pass 100%.', 'lg:col-span-2'],
                    ['maps', 'Maps', 'Bars: matches. Line: Hunter win rate.', ''],
                    ['exit-reasons', 'Why the exits opened', '', ''],
                ];
            @endphp

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                @foreach($cards as [$id, $title, $note, $span])
                    <div class="bg-slate-300 dark:bg-slate-800 border dark:border-slate-500 rounded-xl p-4 {{ $span }}">
                        <div class="text-lg font-semibold">{{ $title }}</div>
                        @if($note !== '')
                            <div class="text-sm text-slate-500 dark:text-slate-400 mb-2">{{ $note }}</div>
                        @endif
                        <div class="relative h-96">
                            <canvas id="chart-{{ $id }}"></canvas>
                            <div class="chart-empty hidden absolute inset-0 items-center justify-center text-slate-400">
                                No data in this period yet.
                            </div>
                        </div>
                    </div>
                @endforeach

                <div class="bg-slate-300 dark:bg-slate-800 border dark:border-slate-500 rounded-xl p-4 lg:col-span-2">
                    <div class="flex flex-wrap items-center justify-between gap-4">
                        <div>
                            <div class="text-lg font-semibold">Heatmap</div>
                            <div class="text-sm text-slate-500 dark:text-slate-400">
                                Map positions of the last {{ AnalyticsEvent::RETENTION_DAYS }} days (top-down, Unreal units). Brighter means more events.
                            </div>
                        </div>
                        <div class="flex gap-3">
                            <select id="heatmap-biome" class="rounded-md bg-slate-200 dark:bg-slate-700 border border-slate-500 px-3 py-1">
                                @forelse($biomes as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @empty
                                    <option value="">No maps recorded yet</option>
                                @endforelse
                            </select>
                            <select id="heatmap-layer" class="rounded-md bg-slate-200 dark:bg-slate-700 border border-slate-500 px-3 py-1">
                                @foreach(MatchAnalyticsQueries::HEATMAP_LAYERS as $value => $label)
                                    <option value="{{ $value }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="flex justify-center mt-4">
                        <canvas id="heatmap" width="800" height="800" class="max-w-full bg-slate-950 rounded-lg"
                                data-url="{{ route('match-analytics.heatmap') }}"></canvas>
                    </div>
                    <div id="heatmap-info" class="text-sm text-center text-slate-400 mt-2"></div>
                </div>
            </div>
        </div>
    </div>

    <script type="application/json" id="match-analytics-data">@json($summary)</script>
</x-layouts.admin>
