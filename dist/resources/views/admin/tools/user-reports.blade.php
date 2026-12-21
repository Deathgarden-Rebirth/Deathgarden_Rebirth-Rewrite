@php
    use App\Enums\Auth\Permissions;
    use App\Enums\Game\PlayerReportReason;
    use App\Http\Controllers\Web\Admin\Tools\PlayerReportsController;
    use App\Http\Requests\Api\Admin\Tools\HandleChatMessageRequest;
    use App\Http\Requests\Api\Admin\Tools\HandleReportRequest;
    use App\Models\Game\Moderation\PlayerReport;
    use Illuminate\Support\Carbon;
    use Illuminate\Support\Str;

    /** @var array{status: string, view: string, reason: string, search: string} $filter */
    /** @var array{open: int, players: int, lastDay: int, lastWeek: int} $stats */
    /** @var ?PlayerReport $selected */
    /** @var ?array $detail */

    $route = route(PlayerReportsController::class);
    $url = fn (array $change = []) => $route.'?'.http_build_query(array_filter(
        array_merge($filter, ['report' => $selected?->id, 'page' => request()->query('page')], $change),
        fn ($value) => $value !== '' && $value !== null,
    ));
    $canBan = auth()->user()?->can(Permissions::USER_BANS->value) ?? false;
    $canMail = auth()->user()?->can(Permissions::INBOX_MAILER->value) ?? false;
    $canChat = auth()->user()?->can(Permissions::CHAT_REPORTS->value) ?? false;
    $iconLink = 'grid size-8 place-items-center rounded-md text-slate-400 transition-colors hover:bg-slate-700 hover:text-white focus-visible:outline-2 focus-visible:outline-indigo-500';
    $time = fn (?Carbon $time) => $time === null ? '-' : $time->format('Y-m-d H:i');
    $duration = function (float $seconds) {
        $seconds = (int) round($seconds);
        return intdiv($seconds, 60).':'.str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT);
    };
@endphp

{{-- Quick links for a reported player --}}
@php
    $quickLinks = function (string $userId) use ($canBan, $canMail, $canChat, $iconLink) {
        return view('admin.tools.partials.player-quick-links', compact('userId', 'canBan', 'canMail', 'canChat', 'iconLink'))->render();
    };
@endphp

<x-layouts.admin>
    <div class="container mx-auto px-2 pb-16">
        <x-admin.ui.page-header title="Player reports" subtitle="Reports players sent from the game, grouped by the reported player. Handling a report can warn, mute or ban the player.">
            <x-slot:actions>
                <x-admin.ui.tabs label="Report status" :items="[
                    ['label' => 'Open', 'href' => $url(['status' => 'open', 'page' => null, 'report' => null]), 'active' => $filter['status'] === 'open', 'count' => $stats['open']],
                    ['label' => 'Handled', 'href' => $url(['status' => 'handled', 'page' => null, 'report' => null]), 'active' => $filter['status'] === 'handled'],
                    ['label' => 'All', 'href' => $url(['status' => 'all', 'page' => null, 'report' => null]), 'active' => $filter['status'] === 'all'],
                ]"/>
                <x-admin.ui.tabs label="Grouping" :items="[
                    ['label' => 'By player', 'href' => $url(['view' => 'players', 'page' => null]), 'active' => $filter['view'] === 'players'],
                    ['label' => 'Every report', 'href' => $url(['view' => 'reports', 'page' => null]), 'active' => $filter['view'] === 'reports'],
                ]"/>
            </x-slot:actions>
        </x-admin.ui.page-header>

        <dl class="grid grid-cols-2 gap-3 md:grid-cols-4">
            <x-admin.ui.stat label="Open reports" :value="$stats['open']" :tone="$stats['open'] > 0 ? 'amber' : null"/>
            <x-admin.ui.stat label="Players with open reports" :value="$stats['players']"/>
            <x-admin.ui.stat label="Reports last 24 h" :value="$stats['lastDay']"/>
            <x-admin.ui.stat label="Reports last 7 days" :value="$stats['lastWeek']"/>
        </dl>

        <form method="get" action="{{ $route }}" class="mt-6 flex flex-wrap items-end gap-3">
            <input type="hidden" name="status" value="{{ $filter['status'] }}">
            <input type="hidden" name="view" value="{{ $filter['view'] }}">
            <x-admin.ui.field label="Search" for="search" class="min-w-72 flex-1">
                <input id="search" type="search" name="search" value="{{ $filter['search'] }}" class="admin-field"
                       placeholder="Player name, user ID, Steam ID, match ID or text">
            </x-admin.ui.field>
            <x-admin.ui.field label="Reason" for="reason" class="w-64">
                <select id="reason" name="reason" class="admin-field">
                    <option value="">Every reason</option>
                    @foreach(PlayerReportReason::cases() as $reason)
                        <option value="{{ $reason->value }}" @selected($filter['reason'] === $reason->value)>{{ $reason->label() }}</option>
                    @endforeach
                </select>
            </x-admin.ui.field>
            <x-admin.ui.button variant="primary">Filter</x-admin.ui.button>
            @if($filter['search'] !== '' || $filter['reason'] !== '')
                <x-admin.ui.button :href="$url(['search' => null, 'reason' => null, 'page' => null])" variant="ghost">Reset</x-admin.ui.button>
            @endif
        </form>

        <div @class(['mt-6 grid items-start gap-6', 'xl:grid-cols-[minmax(0,1fr)_34rem]' => $selected !== null])>
            {{-- List --}}
            <div class="flex min-w-0 flex-col gap-4">
                @if($filter['view'] === 'players')
                    @forelse($groups as $group)
                        @php
                            $user = $users->get($group->reported_user_id);
                            $reports = $groupReports->get($group->reported_user_id, collect());
                            $reasons = $reports->countBy('reason')->sortDesc();
                            $mute = $mutes->get($group->reported_user_id);
                            $isBanned = $bannedIds->has($group->reported_user_id);
                        @endphp
                        <article class="rounded-xl border border-slate-500 bg-slate-800">
                            <header class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-700 p-4">
                                <div class="flex min-w-0 flex-wrap items-center gap-3">
                                    <x-admin.ui.user-chip :user="$user" :user-id="$group->reported_user_id" class="text-lg font-semibold text-white"/>
                                    @if($group->open_total > 0)
                                        <x-admin.ui.pill tone="amber">{{ $group->open_total }} open</x-admin.ui.pill>
                                    @endif
                                    <x-admin.ui.pill :dot="false">{{ $group->total }} {{ Str::plural('report', $group->total) }} from {{ $group->reporters }} {{ Str::plural('player', $group->reporters) }}</x-admin.ui.pill>
                                    @if($isBanned)
                                        <x-admin.ui.pill tone="rose">Banned</x-admin.ui.pill>
                                    @endif
                                    @if($mute)
                                        <x-admin.ui.pill tone="purple">Muted until {{ $mute->muted_until->format('Y-m-d H:i') }}</x-admin.ui.pill>
                                    @endif
                                </div>
                                {!! $quickLinks($group->reported_user_id) !!}
                            </header>

                            @if($reasons->count() > 1)
                                <div class="flex flex-wrap gap-2 px-4 pt-3 text-sm text-slate-400">
                                    @foreach($reasons as $reason => $count)
                                        <span class="rounded-md bg-slate-900/60 px-2 py-0.5">{{ PlayerReportReason::labelFor($reason) }} <span class="tabular-nums text-slate-300">{{ $count }}</span></span>
                                    @endforeach
                                </div>
                            @endif

                            <ul class="divide-y divide-slate-700/70 p-2">
                                @foreach($reports as $report)
                                    @include('admin.tools.partials.report-row', ['report' => $report, 'showReported' => false])
                                @endforeach
                            </ul>
                        </article>
                    @empty
                        <x-admin.ui.section class="text-center text-slate-400">
                            {{ $filter['status'] === 'open' ? 'No open reports. Nice.' : 'No reports match these filters.' }}
                        </x-admin.ui.section>
                    @endforelse

                    <div>{{ $groups->links() }}</div>
                @else
                    @if($reports->isEmpty())
                        <x-admin.ui.section class="text-center text-slate-400">
                            {{ $filter['status'] === 'open' ? 'No open reports. Nice.' : 'No reports match these filters.' }}
                        </x-admin.ui.section>
                    @else
                        <ul class="divide-y divide-slate-700/70 rounded-xl border border-slate-500 bg-slate-800 p-2">
                            @foreach($reports as $report)
                                @include('admin.tools.partials.report-row', ['report' => $report, 'showReported' => true])
                            @endforeach
                        </ul>
                        <div>{{ $reports->links() }}</div>
                    @endif
                @endif
            </div>

            {{-- Detail panel --}}
            @if($selected !== null)
                @php
                    $reported = $selected->reportedUser;
                    $reporter = $selected->reportingUser;
                    $ownLines = collect($detail['chat'])->where('userId', $selected->reported_user_id)->pluck('message')->all();
                @endphp
                <aside id="report-detail" class="flex flex-col gap-4 rounded-xl border border-indigo-500 bg-slate-800 p-4 xl:sticky xl:top-4 xl:max-h-[calc(100vh-2rem)] xl:overflow-y-auto">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="text-xl font-semibold">Report #{{ $selected->id }}</h2>
                                @if($selected->handled)
                                    <x-admin.ui.pill tone="green">Handled</x-admin.ui.pill>
                                @else
                                    <x-admin.ui.pill tone="amber">Open</x-admin.ui.pill>
                                @endif
                            </div>
                            <p class="mt-1 text-sm text-slate-400">
                                {{ $time($selected->created_at) }} ({{ $selected->created_at?->diffForHumans() }})
                            </p>
                        </div>
                        <a href="{{ $url(['report' => null]) }}" class="{{ $iconLink }}" title="Close" aria-label="Close the report">✕</a>
                    </div>

                    {{-- People --}}
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="rounded-lg border border-rose-500/40 bg-rose-500/10 p-3">
                            <div class="text-xs uppercase tracking-wide text-rose-300">Reported</div>
                            <x-admin.ui.user-chip :user="$reported" :user-id="$selected->reported_user_id" class="mt-1 font-semibold text-white"/>
                            <div class="mt-2 flex flex-wrap gap-1.5">
                                @if($detail['activeBan'])
                                    <x-admin.ui.pill tone="rose">Banned until {{ Carbon::parse($detail['activeBan']->end_date)->format('Y-m-d') }}</x-admin.ui.pill>
                                @endif
                                @if($detail['activeMute'])
                                    <x-admin.ui.pill tone="purple">Muted until {{ $detail['activeMute']->muted_until->format('Y-m-d H:i') }}</x-admin.ui.pill>
                                @endif
                            </div>
                            <dl class="mt-2 grid grid-cols-3 gap-2 text-sm">
                                <div><dt class="text-xs text-slate-400">Other open</dt><dd class="tabular-nums">{{ $detail['otherOpen'] }}</dd></div>
                                <div><dt class="text-xs text-slate-400">Bans</dt><dd class="tabular-nums">{{ $detail['banCount'] }}</dd></div>
                                <div><dt class="text-xs text-slate-400">Chat cases</dt><dd class="tabular-nums">{{ $detail['chatCases'] }}</dd></div>
                            </dl>
                            <div class="mt-2">{!! $quickLinks($selected->reported_user_id) !!}</div>
                        </div>
                        <div class="rounded-lg border border-sky-500/40 bg-sky-500/10 p-3">
                            <div class="text-xs uppercase tracking-wide text-sky-300">Reported by</div>
                            <x-admin.ui.user-chip :user="$reporter" :user-id="$selected->reporting_user_id" class="mt-1 font-semibold text-white"/>
                            <p class="mt-2 text-sm text-slate-400">
                                Sent {{ $detail['reportsMade'] }} {{ Str::plural('report', $detail['reportsMade']) }} in total.
                            </p>
                        </div>
                    </div>

                    {{-- Report --}}
                    <div class="rounded-lg border border-slate-600 bg-slate-900/50 p-3">
                        <div class="text-xs uppercase tracking-wide text-slate-400">Reason</div>
                        <div class="font-semibold">{{ PlayerReportReason::labelFor($selected->reason) }}</div>
                        <div class="mt-3 text-xs uppercase tracking-wide text-slate-400">Details from the reporter</div>
                        <p class="whitespace-pre-line break-words text-slate-200">{{ filled($selected->details) ? $selected->details : 'No details written.' }}</p>
                    </div>

                    {{-- Match --}}
                    <details class="rounded-lg border border-slate-600 bg-slate-900/50 p-3" open>
                        <summary class="cursor-pointer font-semibold">Match</summary>
                        <p class="mt-1 font-mono text-xs text-slate-400 break-all">{{ $selected->match_id }}</p>
                        <table class="mt-2 text-sm">
                            <thead>
                            <tr>
                                <th>Player</th>
                                <th>Side</th>
                                <th>State</th>
                                <th>XP</th>
                                <th>Time</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach($detail['players'] as $player)
                                <tr @class(['bg-rose-900/40!' => $player->isReportedPlayer, 'bg-sky-900/40!' => $player->isReportingPlayer])>
                                    <td class="max-w-40">
                                        <x-admin.ui.user-chip :user="$detail['names']->get($player->playerId)" :user-id="$player->playerId"/>
                                    </td>
                                    <td>{{ $player->faction?->value === 'Runner' ? 'Scavenger' : $player->faction?->value }}</td>
                                    <td class="text-xs">{{ $player->characterState?->value }}</td>
                                    <td data-numeric>{{ number_format($player->totalXpEarned) }}</td>
                                    <td data-numeric>{{ $duration($player->playtimeInSeconds) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </details>

                    {{-- Chat --}}
                    <details class="rounded-lg border border-slate-600 bg-slate-900/50 p-3" @if($ownLines !== []) open @endif>
                        <summary class="cursor-pointer font-semibold">
                            Match chat
                            <span class="font-normal text-slate-400">({{ count($detail['chat']) }} {{ Str::plural('message', count($detail['chat'])) }}, {{ count($ownLines) }} from the reported player, marked red)</span>
                        </summary>
                        <div class="mt-2 [&>div]:min-w-0! [&>div]:max-h-96!">
                            <x-admin.full-chat :lines="$detail['chat']" :flagged-user-id="$selected->reported_user_id" :flagged-messages="$ownLines"/>
                        </div>
                    </details>

                    {{-- Earlier reports --}}
                    @if($detail['otherReports']->isNotEmpty())
                        <details class="rounded-lg border border-slate-600 bg-slate-900/50 p-3">
                            <summary class="cursor-pointer font-semibold">Other reports about this player</summary>
                            <ul class="mt-2 flex flex-col gap-2 text-sm">
                                @foreach($detail['otherReports'] as $other)
                                    <li class="flex flex-wrap items-center gap-x-3 gap-y-1">
                                        <a href="{{ $url(['report' => $other->id]) }}#report-detail" class="tabular-nums text-indigo-300 hover:underline">{{ $time($other->created_at) }}</a>
                                        <span>{{ PlayerReportReason::labelFor($other->reason) }}</span>
                                        <span class="text-slate-400">by {{ $other->reportingUser?->last_known_username ?? 'unknown' }}</span>
                                        @if($other->handled)
                                            <span class="text-slate-400">· {{ Str::limit($other->consequences, 60) }}</span>
                                        @else
                                            <x-admin.ui.pill tone="amber">Open</x-admin.ui.pill>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </details>
                    @endif

                    {{-- Handling --}}
                    @if($selected->handled)
                        <div class="rounded-lg border border-green-600/50 bg-green-500/10 p-3">
                            <div class="text-xs uppercase tracking-wide text-green-300">Handled</div>
                            <p class="mt-1 whitespace-pre-line">{{ $selected->consequences ?: 'No notes.' }}</p>
                            <div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-sm text-slate-400">
                                <span class="inline-flex items-center gap-2">by <x-admin.ui.user-chip :user="$selected->handledBy" :link="false"/> · {{ $time($selected->updated_at) }}</span>
                                <form method="post" action="{{ route('reports.reopen', ['report' => $selected->id]) }}">
                                    @csrf
                                    <x-admin.ui.button size="sm">Reopen</x-admin.ui.button>
                                </form>
                            </div>
                        </div>
                    @else
                        <form method="post" action="{{ route('reports.handle', ['report' => $selected->id]) }}" class="flex flex-col gap-3 rounded-lg border border-slate-600 bg-slate-900/50 p-3" data-report-handle>
                            @csrf
                            <div class="font-semibold">Handle this report</div>

                            <fieldset class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                                <legend class="sr-only">Consequence</legend>
                                @foreach(HandleReportRequest::CONSEQUENCES as $value => $label)
                                    @continue(! $canBan && str_ends_with($value, '-ban'))
                                    <label class="admin-option">
                                        <input type="radio" class="admin-check" name="consequence" value="{{ $value }}" data-consequence required @checked($value === old('consequence', 'none'))>
                                        {{ $label }}
                                    </label>
                                @endforeach
                            </fieldset>
                            @error('consequence') <p class="text-sm text-rose-400">{{ $message }}</p> @enderror

                            <p data-for="none" class="text-sm text-slate-400">Closes the report. The player isn't told.</p>
                            <p data-for="warning" class="hidden text-sm text-slate-400">Sends an official warning to the player's inbox with the report reason. The reporter isn't named.</p>

                            <div data-for="chat-mute" class="hidden flex-wrap items-end gap-3 text-sm">
                                <x-admin.ui.field label="Mute for" for="mute_duration">
                                    <select id="mute_duration" name="mute_duration" data-duration="mute" class="admin-field">
                                        @foreach(HandleChatMessageRequest::MUTE_DURATIONS as $value => $label)
                                            <option value="{{ $value }}" @selected($value === '24h')>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </x-admin.ui.field>
                                <x-admin.ui.field label="Until ({{ config('app.timezone') }})" for="mute_until" data-custom-until="mute" class="hidden">
                                    <input id="mute_until" type="datetime-local" name="mute_until" class="admin-field">
                                </x-admin.ui.field>
                                <p class="w-full text-slate-400">Blocks the player's chat and tells them in the inbox.</p>
                            </div>

                            @if($canBan)
                                <div data-for="temporary-ban permanent-ban" class="hidden flex-col gap-3 rounded-md border border-rose-600/60 p-3 text-sm">
                                    <div class="flex flex-wrap items-end gap-3">
                                        <x-admin.ui.field label="Ban for" for="ban_duration" data-for="temporary-ban" class="hidden">
                                            <select id="ban_duration" name="ban_duration" data-duration="ban" class="admin-field">
                                                @foreach(HandleChatMessageRequest::BAN_DURATIONS as $value => $label)
                                                    <option value="{{ $value }}" @selected($value === '3d')>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </x-admin.ui.field>
                                        <x-admin.ui.field label="Until ({{ config('app.timezone') }})" for="ban_until" data-custom-until="ban" class="hidden">
                                            <input id="ban_until" type="datetime-local" name="ban_until" class="admin-field">
                                        </x-admin.ui.field>
                                    </div>
                                    <x-admin.ui.field label="Reason shown on the ban screen" for="ban_reason">
                                        <input id="ban_reason" type="text" name="ban_reason" maxlength="255" class="admin-field"
                                               value="{{ old('ban_reason', 'Reported by players: '.PlayerReportReason::labelFor($selected->reason)) }}">
                                    </x-admin.ui.field>
                                    <label class="flex items-center gap-2">
                                        <input type="checkbox" class="admin-check" name="confirm_ban" value="1">
                                        I confirm this ban
                                    </label>
                                </div>
                            @endif

                            <x-admin.ui.field label="Notes (only moderators see them)" for="consequences">
                                <textarea id="consequences" name="consequences" rows="3" class="admin-field">{{ old('consequences') }}</textarea>
                            </x-admin.ui.field>

                            @if($detail['otherOpen'] > 0)
                                <label class="admin-option">
                                    <input type="checkbox" class="admin-check" name="close_others" value="1" checked>
                                    Also close the player's {{ $detail['otherOpen'] }} other open {{ Str::plural('report', $detail['otherOpen']) }} with this decision
                                </label>
                            @endif

                            @foreach(['mute_until', 'ban_until', 'confirm_ban', 'ban_reason'] as $field)
                                @error($field) <p class="text-sm text-rose-400">{{ $message }}</p> @enderror
                            @endforeach

                            <div class="flex justify-end">
                                <x-admin.ui.button variant="primary">Save decision</x-admin.ui.button>
                            </div>
                        </form>
                    @endif
                </aside>
            @endif
        </div>
    </div>

    <script>
        // Shows the options of the selected consequence (mute duration, ban reason ...)
        document.addEventListener('change', (event) => {
            const form = event.target.closest('form[data-report-handle]');
            if (!form) return;

            if (event.target.matches('[data-consequence]')) {
                const selected = event.target.value;
                form.querySelectorAll('[data-for]').forEach((element) => {
                    const show = element.dataset.for.split(' ').includes(selected);
                    element.classList.toggle('hidden', !show);
                    // Containers that lay out their children in a row or column need flex back
                    if (element.classList.contains('flex-col') || element.classList.contains('flex-wrap')) {
                        element.classList.toggle('flex', show);
                    }
                });
            }

            if (event.target.matches('[data-duration]')) {
                form.querySelectorAll('[data-custom-until="' + event.target.dataset.duration + '"]').forEach((element) => {
                    element.classList.toggle('hidden', event.target.value !== 'custom');
                });
            }
        });

        // Show the right options again after a failed save
        document.querySelectorAll('form[data-report-handle] [data-consequence]:checked').forEach((input) => {
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });

        // Bans need a second confirmation
        document.addEventListener('submit', (event) => {
            const selected = event.target.querySelector('[data-consequence]:checked');
            if (event.target.matches('form[data-report-handle]') && selected && selected.value.endsWith('-ban') && !confirm('Create this ban now?')) {
                event.preventDefault();
            }
        });
    </script>
</x-layouts.admin>
