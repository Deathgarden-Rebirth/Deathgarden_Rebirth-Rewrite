@php
    use App\Http\Controllers\Web\Admin\Tools\ChatMessageController;
    use App\Http\Controllers\Web\Admin\Tools\ProfanityTermsController;
    use App\Services\Moderation\ProfanityCategory;

    /** @var \Illuminate\Pagination\LengthAwarePaginator|\App\Models\Admin\BadChatMessage[] $messages */
    /** @var \Illuminate\Support\Collection $offenses */
    /** @var \Illuminate\Support\Collection $matches */
    /** @var array $chats */
    /** @var array $stats */
    /** @var string $tab */
    /** @var string $search */
    /** @var ?ProfanityCategory $category */
    /** @var ?string $type */

    $route = route(ChatMessageController::class);
    $tabUrl = fn (string $value) => $route.'?'.http_build_query(array_filter([
        'tab' => $value,
        'search' => $search,
        'category' => $category?->value,
        'type' => $type,
    ]));
    $select = 'rounded-md bg-slate-200 dark:bg-slate-700 border border-slate-500 px-3 py-2';
    $card = 'bg-slate-300 dark:bg-slate-800 border dark:border-slate-500 rounded-xl p-4';
@endphp

<x-layouts.admin>
    <div class="w-full p-2 md:px-16 bg-inherit">
        <div class="container mx-auto flex flex-col gap-6 my-6">
            <div class="flex flex-wrap items-baseline justify-between gap-4">
                <span class="headline">Chat Profanity Alarm</span>
                <a href="{{ route(ProfanityTermsController::class) }}" class="text-sm underline text-slate-400 hover:text-white">
                    Edit word lists and test messages
                </a>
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
                    ['Unhandled', $stats['unhandled'], route(ChatMessageController::class, ['tab' => 'unhandled'])],
                    ['Last 24 hours', $stats['lastDay'], null],
                    ['Last 7 days', $stats['lastWeek'], null],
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
                    <div class="text-sm text-slate-500 dark:text-slate-400 text-center">Top offenders (30 days)</div>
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
                            @if($value === 'unhandled' && $stats['unhandled'] > 0)
                                <span class="ml-1 rounded-full bg-yellow-300 text-black text-xs px-2">{{ $stats['unhandled'] }}</span>
                            @endif
                        </a>
                    @endforeach
                </div>

                <form method="get" action="{{ $route }}" class="flex flex-wrap items-end gap-3">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <input type="search" name="search" value="{{ $search }}" placeholder="Message, player name or ID"
                           class="{{ $select }} w-64">
                    <select name="category" class="{{ $select }}">
                        <option value="">All categories</option>
                        @foreach([ProfanityCategory::Slur, ProfanityCategory::Insult] as $option)
                            <option value="{{ $option->value }}" @selected($category === $option)>{{ $option->label() }}</option>
                        @endforeach
                    </select>
                    <select name="type" class="{{ $select }}">
                        <option value="">Chat and names</option>
                        @foreach(ChatMessageController::TYPES as $value => $label)
                            <option value="{{ $value }}" @selected($type === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="rounded-md bg-blue-600 hover:bg-blue-500 text-white px-4 py-2">Filter</button>
                    @if($search !== '' || $category !== null || $type !== null)
                        <a href="{{ $route.'?tab='.$tab }}" class="rounded-md border border-slate-500 px-4 py-2">Reset</a>
                    @endif
                </form>
            </div>

            @if($messages->isEmpty())
                <div class="{{ $card }} text-center text-xl py-12 text-slate-400">
                    @if($tab === 'unhandled' && $search === '' && $category === null && $type === null)
                        Nothing to handle.
                    @else
                        No flagged messages match.
                    @endif
                </div>
            @else
                <div class="flex flex-col gap-4">
                    @foreach($messages as $message)
                        <x-admin.tools.chat-message-entry
                            :$message
                            :offenses="(int) ($offenses[$message->user_id] ?? 0)"
                            :match="$message->match_id ? $matches->get($message->match_id) : null"
                            :chat="$message->match_id ? ($chats[$message->match_id] ?? []) : []"
                            :actions="$actions->get($message->id, collect())->all()"
                            :mute="$mutes->get($message->user_id)"
                        />
                    @endforeach
                </div>
            @endif

            <div>
                {{ $messages->links() }}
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
