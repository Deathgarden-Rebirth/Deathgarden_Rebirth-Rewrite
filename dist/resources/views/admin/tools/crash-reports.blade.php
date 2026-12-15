@php
    use App\Http\Controllers\Web\Admin\Tools\CrashReportsController;
    use App\Models\Admin\CrashReport;

    /** @var array{version: string, signature: string, search: string, platform: string, days: int} $filter */
    /** @var \Illuminate\Support\Collection $top */
    /** @var int $total */
    /** @var int $wineCount */
    /** @var \Illuminate\Support\Collection<string> $versions */
    /** @var \Illuminate\Pagination\LengthAwarePaginator|CrashReport[] $reports */

    $route = route(CrashReportsController::class);
    $input = 'rounded-md bg-slate-200 dark:bg-slate-700 border border-slate-500 px-3 py-2';
    $card = 'bg-slate-300 dark:bg-slate-800 border dark:border-slate-500 rounded-xl p-4';
    $withFilter = fn (array $change) => $route.'?'.http_build_query(array_filter(array_merge($filter, $change), fn ($v) => $v !== '' && $v !== null));
    $duration = function (?int $seconds) {
        if ($seconds === null) return '-';
        if ($seconds < 60) return $seconds.' s';
        if ($seconds < 3600) return intdiv($seconds, 60).' min';
        return intdiv($seconds, 3600).' h '.intdiv($seconds % 3600, 60).' min';
    };
@endphp

<x-layouts.admin>
    <div class="w-full p-2 md:px-16 bg-inherit">
        <div class="container mx-auto flex flex-col gap-6 my-6">
            <div class="flex flex-wrap items-baseline justify-between gap-4">
                <span class="headline">Crash Reports</span>
                <span class="text-sm text-slate-400">
                    {{ $total }} crash{{ $total === 1 ? '' : 'es' }} in the last {{ $filter['days'] }} days,
                    {{ $wineCount }} under Wine/Proton. Minidumps and full stacks are in BugSplat.
                </span>
            </div>

            <form method="GET" action="{{ $route }}" class="flex flex-wrap items-center gap-3">
                <select name="version" class="{{ $input }}">
                    <option value="">All versions</option>
                    @foreach($versions as $version)
                        <option value="{{ $version }}" @selected($filter['version'] === $version)>{{ $version }}</option>
                    @endforeach
                </select>
                <select name="platform" class="{{ $input }}">
                    <option value="">Windows and Wine</option>
                    <option value="windows" @selected($filter['platform'] === 'windows')>Windows only</option>
                    <option value="wine" @selected($filter['platform'] === 'wine')>Wine/Proton only</option>
                </select>
                <select name="days" class="{{ $input }}">
                    @foreach([1, 7, 30, 90, 180] as $days)
                        <option value="{{ $days }}" @selected($filter['days'] === $days)>Last {{ $days }} day{{ $days === 1 ? '' : 's' }}</option>
                    @endforeach
                </select>
                <input type="text" name="search" value="{{ $filter['search'] }}" placeholder="Steam id, crash GUID, BugSplat id, GPU, comment" class="{{ $input }} min-w-80">
                @if($filter['signature'] !== '')
                    <input type="hidden" name="signature" value="{{ $filter['signature'] }}">
                @endif
                <button type="submit" class="rounded-md bg-blue-600 hover:bg-blue-500 text-white px-4 py-2">Filter</button>
                <a href="{{ $route }}" class="rounded-md border border-slate-500 px-4 py-2">Reset</a>
            </form>

            <div class="{{ $card }} overflow-x-auto">
                <span class="text-lg font-semibold">Most frequent crashes</span>
                @if($top->isEmpty())
                    <div class="text-slate-400 mt-2">No crashes in this period.</div>
                @else
                    <table class="mt-2">
                        <thead>
                        <tr>
                            <th>Module</th>
                            <th>Signature (first frames)</th>
                            <th>Crashes</th>
                            <th>Players</th>
                            <th>Last seen</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($top as $row)
                            <tr @class(['bg-blue-900/30' => $filter['signature'] === $row->signature])>
                                <td class="font-semibold">{{ $row->crash_module }}</td>
                                <td class="font-mono text-xs">
                                    <a href="{{ $withFilter(['signature' => $row->signature]) }}" class="hover:underline">{{ $row->signature }}</a>
                                </td>
                                <td data-numeric>{{ $row->total }}</td>
                                <td data-numeric>{{ $row->players }}</td>
                                <td class="text-sm">{{ \Illuminate\Support\Carbon::parse($row->last_seen)->diffForHumans() }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
            </div>

            @if($filter['signature'] !== '')
                <div class="flex items-center gap-3 text-sm">
                    <span>Showing only <span class="font-mono">{{ $filter['signature'] }}</span></span>
                    <a href="{{ $withFilter(['signature' => '']) }}" class="underline text-slate-400 hover:text-white">Show all</a>
                </div>
            @endif

            @if($reports->isEmpty())
                <div class="{{ $card }} text-center text-slate-400">No crash reports.</div>
            @else
                <div class="overflow-x-auto">
                    <table>
                        <thead>
                        <tr>
                            <th>Time</th>
                            <th>Player</th>
                            <th>Version</th>
                            <th>Crash</th>
                            <th>System</th>
                            <th>Comment</th>
                            <th>BugSplat</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($reports as $report)
                            <tr class="align-top">
                                <td class="text-sm whitespace-nowrap" title="{{ $report->crash_guid }}">
                                    {{ $report->created_at->format('Y-m-d H:i') }}
                                    <div class="text-slate-400">after {{ $duration($report->seconds_since_start) }}</div>
                                </td>
                                <td class="text-sm">
                                    @if($report->user)
                                        <a href="{{ route('user.details', ['user' => $report->user->id]) }}" target="_blank" class="font-semibold hover:underline">
                                            {{ $report->user->last_known_username ?? $report->user->id }}
                                        </a>
                                    @elseif($report->steam_id)
                                        <span class="text-slate-400" title="No account with this Steam id">{{ $report->steam_id }}</span>
                                    @else
                                        <span class="text-slate-400">unknown</span>
                                    @endif
                                    @if($report->unattended)
                                        <div class="text-xs text-slate-400">headless, sent automatically</div>
                                    @endif
                                </td>
                                <td class="text-sm whitespace-nowrap">{{ $report->game_version }}</td>
                                <td class="text-sm">
                                    <div class="font-semibold">{{ $report->crash_module ?? $report->crash_type ?? '-' }}</div>
                                    @if($report->signature)
                                        <a href="{{ $withFilter(['signature' => $report->signature]) }}" class="font-mono text-xs text-slate-400 hover:underline">{{ $report->signature }}</a>
                                    @endif
                                    @if($report->error_message)
                                        <div class="text-xs text-red-400 break-all">{{ \Illuminate\Support\Str::limit($report->error_message, 200) }}</div>
                                    @endif
                                </td>
                                <td class="text-xs">
                                    <div>{{ $report->gpu }}</div>
                                    <div class="text-slate-400">{{ $report->cpu }}@if($report->ram_gb), {{ $report->ram_gb }} GB @endif</div>
                                    <div class="text-slate-400">
                                        {{ $report->os }}
                                        @if($report->isWine())
                                            <span class="ml-1 rounded bg-purple-800 px-1 text-white" title="{{ $report->wine_host }}">Wine {{ $report->wine_version }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="text-sm max-w-80 whitespace-pre-line break-words">{{ $report->comment }}</td>
                                <td class="text-sm whitespace-nowrap">
                                    @if($report->bugsplat_url)
                                        <a href="{{ $report->bugsplat_url }}" target="_blank" rel="noopener" class="underline">#{{ $report->bugsplat_crash_id }}</a>
                                    @elseif($report->bugsplat_crash_id)
                                        #{{ $report->bugsplat_crash_id }}
                                    @else
                                        <span class="text-slate-400" title="The upload to BugSplat failed">not uploaded</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="mt-4">
                    {{ $reports->links() }}
                </div>
            @endif
        </div>
    </div>
</x-layouts.admin>
