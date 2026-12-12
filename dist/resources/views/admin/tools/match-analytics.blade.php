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
                    ['hunters', 'Hunters: pick rate and win rate', 'Pick rate: share of the Hunters played. Win rate: matches where the Hunters were the dominant faction.', ''],
                    ['runners', 'Scavengers: pick rate and escape rate', 'Pick rate: share of the Scavengers played. Escape rate: share of them that escaped.', ''],
                    ['timeline', 'Match timeline', 'Average downs, deaths and escaped chases per match minute, over the matches with stored events (last '.AnalyticsEvent::RETENTION_DAYS.' days at most).', ''],
                    ['match-averages', 'Average per match', 'Downs, deaths and escaped chases per match, over the same matches as the timeline.', ''],
                    ['durations', 'Match length by match size', 'Average and median length per match configuration (1v4, 1v5 ...). Matches from before 2026-12-12 use the player count the game reported instead.', ''],
                    ['disconnects', 'Disconnected players', 'Bars: players that left a match. Lines: share of the Hunters and Scavengers that left.', ''],
                    ['blood', 'Blood per Scavenger', 'Blood collected and delivered per Scavenger and match. The tooltip has the share delivered.', ''],
                    ['gains-xp', 'Experience per match', 'Average experience a player earned per match without match bonuses. The tooltip has what was paid out with bonuses. Matches since 2026-12-12.', ''],
                    ['gains-currency', 'Currency per match', 'Average currency a player earned per match without match bonuses. The tooltip has what was paid out with bonuses. Matches since 2026-12-12.', ''],
                    ['vambrace', 'Vambrace power accuracy', 'Characters affected per vambrace bolt (special bolts only, no arrows). Area and team bolts can affect several characters, so this can pass 100%.', ''],
                    ['hunter-perks', 'Hunter perks', 'Pick rate and win rate per perk. Deny Deny Deny is left out, every Hunter has it.', ''],
                    ['runner-perks', 'Scavenger perks', 'Pick rate and escape rate per perk.', ''],
                    ['hunter-powers', 'Hunter powers', 'Pick rate and win rate per power. Supercharge is left out, every Hunter has it.', ''],
                    ['runner-powers', 'Scavenger powers', 'Pick rate and escape rate per power.', ''],
                    ['weapons', 'Hunter weapon accuracy', 'Character hits per shot, and headshots per character hit.', ''],
                    ['exit-reasons', 'Why the exits opened', '', ''],
                    ['game-modes', 'Game modes played', 'Share of the matches per game mode (match configuration), every enabled one. Matches since 2026-12-12. The tooltip has the matches and the average length.', 'lg:col-span-2'],
                    ['maps', 'Maps played', 'Share of the matches per map, every map of the pool. The tooltip has the matches and the average length.', 'lg:col-span-2'],
                ];
            @endphp

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                @foreach($cards as [$id, $title, $note, $span])
                    <div class="bg-slate-300 dark:bg-slate-800 border dark:border-slate-500 rounded-xl p-4 {{ $span }}">
                        <div class="text-lg font-semibold">{{ $title }}</div>
                        @if($note !== '')
                            <div class="text-sm text-slate-500 dark:text-slate-400 mb-2">{{ $note }}</div>
                        @endif
                        <div class="relative {{ in_array($id, ['maps', 'game-modes']) ? 'h-[36rem]' : 'h-96' }}">
                            <canvas id="chart-{{ $id }}"></canvas>
                            <div class="chart-empty hidden absolute inset-0 items-center justify-center text-slate-400">
                                No data in this period yet.
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <script type="application/json" id="match-analytics-data">@json($summary)</script>
</x-layouts.admin>
