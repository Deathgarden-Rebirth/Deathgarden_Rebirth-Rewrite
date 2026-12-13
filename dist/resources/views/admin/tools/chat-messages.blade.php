@php
    use App\Http\Controllers\Web\Admin\Tools\ChatMessageController;
    use App\Http\Controllers\Web\Admin\Tools\ProfanityTermsController;
    use App\Services\Moderation\ProfanityCategory;

    /** @var array $stats */
    /** @var string $tab */
    /** @var string $search */
    /** @var ?ProfanityCategory $category */
    // Case tabs: $cases, $previousCases, $matches, $maps, $chats, $mutes
    // Player names tab: $messages, $offenses, $actions, $mutes

    $route = route(ChatMessageController::class);
    $tabUrl = fn (string $value) => $route.'?'.http_build_query(array_filter([
        'tab' => $value,
        'search' => $search,
        'category' => $value === 'names' ? null : $category?->value,
    ]));
    $select = 'rounded-md bg-slate-200 dark:bg-slate-700 border border-slate-500 px-3 py-2';
    $card = 'bg-slate-300 dark:bg-slate-800 border dark:border-slate-500 rounded-xl p-4';
    // Mutes tab: $activeMutes
    $list = match ($tab) {
        'names' => $messages,
        'mutes' => $activeMutes,
        default => $cases,
    };
    $activeMuteCount = \App\Models\Game\Moderation\ChatMute::active()->count();
@endphp

<x-layouts.admin>
    <div class="w-full p-2 md:px-16 bg-inherit">
        <div class="container mx-auto flex flex-col gap-6 my-6">
            <div class="flex flex-wrap items-baseline justify-between gap-4">
                <span class="headline">Chat Profanity Alarm</span>
                @unless(extension_loaded('mbstring') && extension_loaded('intl'))
                    <div class="w-full rounded-md bg-red-700 text-white px-4 py-2">
                        The PHP extensions
                        {{ implode(' and ', array_filter([extension_loaded('mbstring') ? null : 'mbstring', extension_loaded('intl') ? null : 'intl'])) }}
                        are missing on this server. The chat filter and this page run very slowly without them, and chat checks may time out
                        (the game then lets messages through). Install them in the server's Docker image.
                    </div>
                @endunless
                <a href="{{ route(ProfanityTermsController::class) }}" class="text-sm underline text-slate-400 hover:text-white">
                    Edit word lists and test messages
                </a>
            </div>

            <div class="text-sm text-slate-500 dark:text-slate-400 -mt-3">
                One case per player and match. A case shows up when its match is over (blocking in game is instant).
            </div>

            @if($errors->any())
                <div class="rounded-md border border-red-600 bg-red-900/40 px-4 py-2">
                    <span class="font-semibold">Not saved:</span>
                    @foreach($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif

            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                @foreach([
                    ['Open cases', $stats['open'], route(ChatMessageController::class, ['tab' => 'open'])],
                    ['Cases last 24 hours', $stats['lastDay'], null],
                    ['Cases last 7 days', $stats['lastWeek'], null],
                ] as [$label, $value, $link])
                    <div class="{{ $card }} text-center">
                        <div class="text-sm text-slate-500 dark:text-slate-400">{{ $label }}</div>
                        @if($link)
                            <a href="{{ $link }}" class="block text-3xl font-bold mt-1 hover:underline">{{ number_format($value) }}</a>
                        @else
                            <div class="text-3xl font-bold mt-1">{{ number_format($value) }}</div>
                        @endif
                    </div>
                @endforeach
                <div class="{{ $card }} col-span-2 lg:col-span-1">
                    <div class="text-sm text-slate-500 dark:text-slate-400 text-center">Most cases (30 days)</div>
                    @forelse($stats['topOffenders'] as $offender)
                        <a href="{{ route(ChatMessageController::class, ['tab' => 'all', 'search' => $offender['userId']]) }}"
                           class="flex items-center gap-2 mt-1 hover:underline">
                            @if($offender['user']?->avatar_small)
                                <img src="{{ $offender['user']->avatar_small }}" alt="" class="size-5 rounded-sm">
                            @endif
                            <span class="truncate">{{ $offender['user']?->last_known_username ?? $offender['userId'] }}</span>
                            <span class="ml-auto font-bold tabular-nums">{{ $offender['total'] }}</span>
                        </a>
                    @empty
                        <div class="text-center mt-2 text-slate-400">Nobody</div>
                    @endforelse
                </div>
            </div>

            <div class="flex flex-wrap items-end justify-between gap-4">
                <div class="flex rounded-md overflow-hidden border border-slate-500">
                    @foreach(ChatMessageController::TABS as $value => $label)
                        <a href="{{ $tabUrl($value) }}"
                            @class([
                                'px-4 py-2',
                                'bg-indigo-700 text-white' => $tab === $value,
                                'bg-slate-200 dark:bg-slate-800 hover:bg-slate-600' => $tab !== $value,
                            ])>
                            {{ $label }}
                            @if($value === 'open' && $stats['open'] > 0)
                                <span class="ml-1 rounded-full bg-yellow-300 text-black text-xs px-2">{{ $stats['open'] }}</span>
                            @endif
                            @if($value === 'names' && $stats['names'] > 0)
                                <span class="ml-1 rounded-full bg-yellow-300 text-black text-xs px-2">{{ $stats['names'] }}</span>
                            @endif
                            @if($value === 'mutes' && $activeMuteCount > 0)
                                <span class="ml-1 rounded-full bg-slate-400 text-black text-xs px-2">{{ $activeMuteCount }}</span>
                            @endif
                        </a>
                    @endforeach
                </div>

                <form method="get" action="{{ $route }}" class="flex flex-wrap items-end gap-3">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <input type="search" name="search" value="{{ $search }}" placeholder="Message, word, player name or ID"
                           class="{{ $select }} w-64">
                    @if(! in_array($tab, ['names', 'mutes'], true))
                        <select name="category" class="{{ $select }}">
                            <option value="">All categories</option>
                            @foreach([ProfanityCategory::Slur, ProfanityCategory::Insult] as $option)
                                <option value="{{ $option->value }}" @selected($category === $option)>{{ $option->label() }}</option>
                            @endforeach
                        </select>
                    @endif
                    <button type="submit" class="rounded-md bg-blue-600 hover:bg-blue-500 text-white px-4 py-2">Filter</button>
                    @if($search !== '' || $category !== null)
                        <a href="{{ $route.'?tab='.$tab }}" class="rounded-md border border-slate-500 px-4 py-2">Reset</a>
                    @endif
                </form>
            </div>

            @if($list->isEmpty())
                <div class="{{ $card }} text-center text-xl py-12 text-slate-400">
                    @if($tab === 'open' && $search === '' && $category === null)
                        Nothing to handle.
                    @elseif($tab === 'mutes' && $search === '')
                        Nobody is muted.
                    @else
                        Nothing matches.
                    @endif
                </div>
            @elseif($tab === 'mutes')
                <div class="{{ $card }} overflow-x-auto">
                    <table class="w-full text-left">
                        <thead class="text-sm text-slate-500 dark:text-slate-400">
                            <tr>
                                <th class="py-2 pr-4">Player</th>
                                <th class="py-2 pr-4">Muted until</th>
                                <th class="py-2 pr-4">Reason</th>
                                <th class="py-2 pr-4">By</th>
                                <th class="py-2"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($activeMutes as $mute)
                                <tr class="border-t border-slate-500">
                                    <td class="py-2 pr-4">
                                        @if($mute->user)
                                            <a href="{{ route('user.details', ['user' => $mute->user_id]) }}" class="flex items-center gap-2 hover:underline" target="_blank">
                                                @if($mute->user->avatar_small)
                                                    <img src="{{ $mute->user->avatar_small }}" alt="" class="size-6 rounded-sm">
                                                @endif
                                                {{ $mute->user->last_known_username ?? $mute->user_id }}
                                            </a>
                                        @else
                                            {{ $mute->user_id }}
                                        @endif
                                    </td>
                                    <td class="py-2 pr-4 whitespace-nowrap" title="{{ $mute->muted_until }}">
                                        {{ \App\Services\Moderation\ModerationInbox::formatTime($mute->muted_until) }}
                                        <span class="text-slate-400 text-sm">({{ $mute->muted_until->diffForHumans() }})</span>
                                    </td>
                                    <td class="py-2 pr-4">{{ $mute->reason ?? '---' }}</td>
                                    <td class="py-2 pr-4">{{ $mute->creator?->last_known_username ?? '---' }}</td>
                                    <td class="py-2 text-right">
                                        <form method="post" action="{{ route('chat-filter.unmute', ['chatMute' => $mute->id]) }}"
                                              onsubmit="return confirm('Lift this chat mute now?')">
                                            @csrf
                                            <button type="submit" class="rounded-md bg-blue-600 hover:bg-blue-500 text-white px-3 py-1">Unmute</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @elseif($tab === 'names')
                <div class="flex flex-col gap-4">
                    @foreach($messages as $message)
                        <x-admin.tools.chat-message-entry
                            :$message
                            :offenses="(int) ($offenses[$message->user_id] ?? 0)"
                            :actions="$actions->get($message->id, collect())->all()"
                            :mute="$mutes->get($message->user_id)"
                        />
                    @endforeach
                </div>
            @else
                <div class="flex flex-col gap-4">
                    @foreach($cases as $case)
                        <x-admin.tools.chat-case-entry
                            :$case
                            :previous-cases="(int) ($previousCases[$case->user_id] ?? 0)"
                            :match="$case->match_id ? $matches->get($case->match_id) : null"
                            :map="$case->match_id ? $maps->get($case->match_id) : null"
                            :chat="$case->match_id ? ($chats[$case->match_id] ?? []) : []"
                            :mute="$mutes->get($case->user_id)"
                        />
                    @endforeach
                </div>
            @endif

            <div>
                {{ $list->links() }}
            </div>
        </div>
    </div>

    <script>
        // Shows the options of the selected consequence in a handle form (mute duration, ban reason, allowlist ...).
        document.addEventListener('change', (event) => {
            const form = event.target.closest('form');
            if (!form) return;

            if (event.target.matches('[data-consequence]')) {
                const selected = event.target.value;
                form.querySelectorAll('[data-for]').forEach((element) => {
                    const show = element.dataset.for.split(' ').includes(selected);
                    element.classList.toggle('hidden', !show);
                    element.classList.toggle('flex', show);
                });
            }

            if (event.target.matches('[data-duration]')) {
                form.querySelectorAll('[data-custom-until="' + event.target.dataset.duration + '"]').forEach((element) => {
                    element.classList.toggle('hidden', event.target.value !== 'custom');
                });
            }
        });

        // Bans need a second confirmation
        document.addEventListener('submit', (event) => {
            const selected = event.target.querySelector('[data-consequence]:checked');
            if (selected && selected.value.endsWith('-ban') && !confirm('Create this ban now?')) {
                event.preventDefault();
            }
        });
    </script>
</x-layouts.admin>
