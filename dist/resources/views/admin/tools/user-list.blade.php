@php
    use App\Enums\Auth\Permissions;
    use App\Http\Controllers\Web\Admin\Tools\PlayerReportsController;
    use App\Http\Controllers\Web\Admin\Tools\UsersController;
    use Illuminate\Support\Carbon;
    use Illuminate\Support\Str;

    /** @var \Illuminate\Pagination\LengthAwarePaginator|\App\Models\User\User[] $userList */
    /** @var string $searchString */
    /** @var string $filter */
    /** @var string $sort */
    /** @var array<string, int> $counts */
    /** @var ?\App\Models\User\User $selected */
    /** @var ?array $summary */

    $route = route(UsersController::class);
    $url = fn (array $change = []) => $route.'?'.http_build_query(array_filter(
        array_merge(['search' => $searchString, 'filter' => $filter, 'sort' => $sort, 'user' => $selected?->id, 'page' => request()->query('page')], $change),
        fn ($value) => $value !== '' && $value !== null && $value !== 'all',
    ));
    $user = auth()->user();
    $canBan = $user?->can(Permissions::USER_BANS->value) ?? false;
    $canMail = $user?->can(Permissions::INBOX_MAILER->value) ?? false;
    $canChat = $user?->can(Permissions::CHAT_REPORTS->value) ?? false;
    $canReports = $user?->can(Permissions::PLAYER_REPORTS->value) ?? false;
    $iconLink = 'grid size-8 place-items-center rounded-md text-slate-400 transition-colors hover:bg-slate-700 hover:text-white focus-visible:outline-2 focus-visible:outline-indigo-500';
    $ago = fn ($time) => $time === null ? 'never' : Carbon::parse($time)->diffForHumans();
@endphp

<x-layouts.admin>
    <div class="container mx-auto px-2 pb-16">
        <x-admin.ui.page-header title="Users" subtitle="Every player account. Search by name, user ID or Steam ID; pick a player for a quick look.">
            <x-slot:actions>
                <x-admin.ui.tabs label="Filter" :items="[
                    ['label' => 'All', 'href' => $url(['filter' => null, 'page' => null]), 'active' => $filter === 'all', 'count' => $counts['all']],
                    ['label' => 'Staff', 'href' => $url(['filter' => 'staff', 'page' => null]), 'active' => $filter === 'staff', 'count' => $counts['staff']],
                    ['label' => 'Banned', 'href' => $url(['filter' => 'banned', 'page' => null]), 'active' => $filter === 'banned', 'count' => $counts['banned']],
                    ['label' => 'Chat muted', 'href' => $url(['filter' => 'muted', 'page' => null]), 'active' => $filter === 'muted', 'count' => $counts['muted']],
                    ['label' => 'Open reports', 'href' => $url(['filter' => 'reported', 'page' => null]), 'active' => $filter === 'reported', 'count' => $counts['reported']],
                ]"/>
            </x-slot:actions>
        </x-admin.ui.page-header>

        <form method="get" action="{{ $route }}" class="flex flex-wrap items-end gap-3">
            @if($filter !== 'all')
                <input type="hidden" name="filter" value="{{ $filter }}">
            @endif
            <x-admin.ui.field label="Search" for="search" class="min-w-72 flex-1">
                <input id="search" type="search" name="search" value="{{ $searchString }}" class="admin-field" autofocus
                       placeholder="Name, user ID or Steam ID (start of the number is enough)">
            </x-admin.ui.field>
            <x-admin.ui.field label="Sort" for="sort" class="w-52">
                <select id="sort" name="sort" class="admin-field" onchange="this.form.submit()">
                    <option value="name" @selected($sort === 'name')>Name</option>
                    <option value="newest" @selected($sort === 'newest')>Newest accounts</option>
                    <option value="active" @selected($sort === 'active')>Last match</option>
                </select>
            </x-admin.ui.field>
            <x-admin.ui.button variant="primary">Search</x-admin.ui.button>
            @if($searchString !== '')
                <x-admin.ui.button :href="$url(['search' => null, 'page' => null])" variant="ghost">Clear</x-admin.ui.button>
            @endif
        </form>

        <p class="mt-3 text-sm text-slate-400">
            {{ number_format($userList->total()) }} {{ Str::plural('player', $userList->total()) }}
            @if($searchString !== '') for "{{ $searchString }}" @endif
        </p>

        <div @class(['mt-3 grid items-start gap-6', 'xl:grid-cols-[minmax(0,1fr)_26rem]' => $selected !== null])>
            {{-- List --}}
            <div class="min-w-0">
                @if($userList->isEmpty())
                    <x-admin.ui.section class="text-center text-slate-400">No players found.</x-admin.ui.section>
                @else
                    <ul class="divide-y divide-slate-700/70 rounded-xl border border-slate-500 bg-slate-800 p-2">
                        @foreach($userList as $row)
                            @php $isSelected = $selected?->id === $row->id; @endphp
                            <li @class([
                                'flex flex-wrap items-center gap-x-4 gap-y-2 rounded-lg px-3 py-2',
                                'bg-indigo-600/20 ring-1 ring-indigo-500' => $isSelected,
                                'hover:bg-slate-700/50' => ! $isSelected,
                            ])>
                                <a href="{{ $url(['user' => $row->id]) }}#user-panel" class="flex min-w-0 flex-1 items-center gap-3">
                                    @if($row->avatar_small)
                                        <img src="{{ $row->avatar_small }}" alt="" class="size-9 shrink-0 rounded-md" loading="lazy">
                                    @else
                                        <span class="grid size-9 shrink-0 place-items-center rounded-md bg-slate-700 text-slate-300">{{ mb_strtoupper(mb_substr($row->last_known_username ?? '?', 0, 1)) }}</span>
                                    @endif
                                    <span class="min-w-0">
                                        <span class="block truncate font-semibold text-white">{{ $row->last_known_username ?? 'No name yet' }}</span>
                                        <span class="block truncate font-mono text-xs text-slate-400">{{ $row->id }} · {{ $row->steam_id }}</span>
                                    </span>
                                </a>

                                <div class="flex flex-wrap items-center gap-1.5">
                                    @if($role = $row->staffRole())
                                        <x-admin.ui.pill tone="sky" :dot="false">{{ $role->label() }}</x-admin.ui.pill>
                                    @endif
                                    @if($bannedIds->has($row->id))
                                        <x-admin.ui.pill tone="rose">Banned</x-admin.ui.pill>
                                    @endif
                                    @if($mutedIds->has($row->id))
                                        <x-admin.ui.pill tone="purple">Muted</x-admin.ui.pill>
                                    @endif
                                    @if($openReports->has($row->id))
                                        <x-admin.ui.pill tone="amber">{{ $openReports->get($row->id) }} open {{ Str::plural('report', $openReports->get($row->id)) }}</x-admin.ui.pill>
                                    @endif
                                </div>

                                <div class="hidden w-40 text-right text-sm text-slate-400 lg:block" title="Last match">
                                    {{ $lastMatches->has($row->id) ? 'Played '.$ago($lastMatches->get($row->id)) : 'No matches' }}
                                </div>

                                @include('admin.tools.partials.player-quick-links', ['userId' => $row->id])
                            </li>
                        @endforeach
                    </ul>
                    <div class="mt-4">{{ $userList->links() }}</div>
                @endif
            </div>

            {{-- Quick look --}}
            @if($selected !== null)
                @php $data = $summary['playerData']; @endphp
                <aside id="user-panel" class="flex flex-col gap-4 rounded-xl border border-indigo-500 bg-slate-800 p-4 scroll-mt-4 xl:sticky xl:top-4">
                    <div class="flex items-start gap-3">
                        @if($selected->avatar_full ?? $selected->avatar_medium)
                            <img src="{{ $selected->avatar_medium ?? $selected->avatar_full }}" alt="" class="size-16 rounded-lg border border-slate-600">
                        @endif
                        <div class="min-w-0 flex-1">
                            <h2 class="truncate text-xl font-semibold">{{ $selected->last_known_username ?? 'No name yet' }}</h2>
                            <div class="mt-1 flex flex-wrap gap-1.5">
                                @if($role = $selected->staffRole())
                                    <x-admin.ui.pill tone="sky" :dot="false">{{ $role->label() }}</x-admin.ui.pill>
                                @endif
                                @if($summary['online'])
                                    <x-admin.ui.pill tone="green">Online{{ $summary['online']->game_state ? ': '.$summary['online']->game_state : '' }}</x-admin.ui.pill>
                                @endif
                                @if($summary['activeBan'])
                                    <x-admin.ui.pill tone="rose" title="{{ $summary['activeBan']->ban_reason }}">Banned until {{ $summary['activeBan']->end_date->format('Y-m-d') }}</x-admin.ui.pill>
                                @endif
                                @if($summary['activeMute'])
                                    <x-admin.ui.pill tone="purple">Muted until {{ $summary['activeMute']->muted_until->format('Y-m-d H:i') }}</x-admin.ui.pill>
                                @endif
                            </div>
                        </div>
                        <a href="{{ $url(['user' => null]) }}" class="{{ $iconLink }}" title="Close" aria-label="Close the quick look">✕</a>
                    </div>

                    <dl class="grid gap-2 rounded-lg border border-slate-600 bg-slate-900/50 p-3 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-slate-400">User ID</dt><dd class="font-mono text-xs break-all text-right">{{ $selected->id }}</dd></div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-slate-400">Steam ID</dt>
                            <dd class="font-mono text-xs"><a href="https://steamcommunity.com/profiles/{{ $selected->steam_id }}" target="_blank" rel="noopener" class="hover:underline">{{ $selected->steam_id }}</a></dd>
                        </div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-400">Account created</dt><dd>{{ $selected->created_at?->format('Y-m-d') }} ({{ $ago($selected->created_at) }})</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-slate-400">Last match</dt><dd>{{ $ago($summary['lastMatch']) }}</dd></div>
                    </dl>

                    <dl class="grid grid-cols-3 gap-2">
                        <x-admin.ui.stat label="Matches" :value="number_format($summary['matches'])" class="px-3! py-2!"/>
                        <x-admin.ui.stat label="Hunter lvl" :value="$data?->hunter_faction_level ?? '-'" class="px-3! py-2!"/>
                        <x-admin.ui.stat label="Scav. lvl" :value="$data?->runner_faction_level ?? '-'" class="px-3! py-2!"/>
                        <x-admin.ui.stat label="Iron" :value="number_format($data?->currency_a ?? 0)" class="px-3! py-2!"/>
                        <x-admin.ui.stat label="Blood Cells" :value="number_format($data?->currency_b ?? 0)" class="px-3! py-2!"/>
                        <x-admin.ui.stat label="Ink Cells" :value="number_format($data?->currency_c ?? 0)" class="px-3! py-2!"/>
                    </dl>

                    <div class="rounded-lg border border-slate-600 bg-slate-900/50 p-3">
                        <div class="text-xs uppercase tracking-wide text-slate-400">Moderation</div>
                        <ul class="mt-2 grid gap-1.5 text-sm">
                            <li class="flex justify-between gap-3">
                                <span>Reports about them</span>
                                @if($canReports && $summary['reportsAgainst'] > 0)
                                    <a href="{{ route(PlayerReportsController::class, ['status' => 'all', 'search' => $selected->id]) }}" class="text-indigo-300 hover:underline">
                                        {{ $summary['reportsAgainst'] }}@if($summary['openReports']) ({{ $summary['openReports'] }} open)@endif
                                    </a>
                                @else
                                    <span class="tabular-nums">{{ $summary['reportsAgainst'] }}</span>
                                @endif
                            </li>
                            <li class="flex justify-between gap-3"><span>Reports they sent</span><span class="tabular-nums">{{ $summary['reportsMade'] }}</span></li>
                            <li class="flex justify-between gap-3"><span>Chat cases</span><span class="tabular-nums">{{ $summary['chatCases'] }}</span></li>
                            <li class="flex justify-between gap-3"><span>Bans (all time)</span><span class="tabular-nums">{{ $summary['bans'] }}</span></li>
                            <li class="flex justify-between gap-3"><span>Inbox messages</span><span class="tabular-nums">{{ $summary['inbox'] }}</span></li>
                        </ul>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2">
                        @include('admin.tools.partials.player-quick-links', ['userId' => $selected->id])
                        <div class="flex gap-2">
                            @if(auth()->user()?->hasRole(\App\Enums\Auth\Roles::Admin->value))
                                <x-admin.ui.button :href="route('user.details', ['user' => $selected->id]).'#role'" size="sm">Change role</x-admin.ui.button>
                            @endif
                            <x-admin.ui.button :href="route('user.details', ['user' => $selected->id])" variant="primary" size="sm">Open player page</x-admin.ui.button>
                        </div>
                    </div>
                </aside>
            @endif
        </div>
    </div>
</x-layouts.admin>
