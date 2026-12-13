@php
    use App\Http\Controllers\Web\Admin\Tools\ChatMessageController;
    use App\Models\Admin\BadChatMessage;

    /** @var BadChatMessage $message */
    /** @var int $offenses */
    /** @var ?\App\Models\Admin\Archive\ArchivedGame $match */

    $id = $message->id;
    $user = $message->user;
    $host = $message->hostUser;
    $isName = $message->type === BadChatMessage::TYPE_USERNAME;
    $canBan = auth()->user()?->can(\App\Enums\Auth\Permissions::USER_BANS->value) ?? false;

    $allowOptions = $disableOptions = [];
    foreach ($message->matches ?? [] as $hit) {
        $language = $hit['language'] ?? 'en';
        $word = mb_strtolower(trim($hit['text'] ?? ''), 'UTF-8');
        if ($word !== '') {
            $allowOptions[$language.'|'.$word] = [$word, $language];
        }
        $disableOptions[$language.'|'.$hit['term']] = [$hit['term'], $language];
    }
@endphp

<div @class([
    'bg-slate-300 dark:bg-slate-800 border rounded-xl p-4 flex flex-col gap-3',
    'dark:border-slate-500' => $message->handled,
    'border-l-4 border-l-red-600 dark:border-slate-500 dark:border-l-red-600' => !$message->handled && $message->category === 'slur',
    'border-l-4 border-l-orange-500 dark:border-slate-500 dark:border-l-orange-500' => !$message->handled && $message->category !== 'slur',
])>
    <div class="flex flex-wrap items-center gap-2 text-sm">
        <span class="rounded-md px-2 py-0.5 bg-slate-500 text-white">{{ $isName ? 'Player name' : 'Chat' }}</span>
        @forelse($message->matchedCategories() as $matchedCategory)
            <span class="rounded-md px-2 py-0.5 {{ BadChatMessage::badgeClass($matchedCategory) }}">{{ $matchedCategory->label() }}</span>
        @empty
            <span class="rounded-md px-2 py-0.5 bg-slate-600 text-white" title="Flagged before the filter stored what matched">Old filter</span>
        @endforelse
        <span class="text-slate-500 dark:text-slate-400" title="{{ $message->created_at?->toDateTimeString() }} (UTC{{ $message->created_at?->format('P') }})">
            {{ $message->created_at?->diffForHumans() }}
        </span>
        <span class="text-slate-500">#{{ $id }}</span>

        <span class="ml-auto">
            @if($message->handled)
                <span class="inline-flex items-center gap-1 rounded-md px-2 py-0.5 bg-green-700 text-white">
                    <x-icons.checkmark class="size-4"/>
                    {{ $message->consequenceLabel() ?? 'Handled' }}
                </span>
                <span class="text-slate-400">by {{ $message->handledBy?->last_known_username ?? 'unknown' }}</span>
            @else
                <span class="rounded-md px-2 py-0.5 bg-yellow-300 text-black">Unhandled</span>
            @endif
        </span>
    </div>

    <div class="flex flex-wrap items-center gap-x-6 gap-y-2">
        @if($user !== null)
            <a href="{{ route('user.details', ['user' => $user->id]) }}" target="_blank" class="flex items-center gap-2 hover:underline">
                <img src="{{ $user->avatar_small }}" alt="" class="size-8 rounded-md">
                <span class="font-semibold">{{ $user->last_known_username ?? $user->id }}</span>
            </a>
        @else
            <span class="text-slate-400">Unknown player {{ $message->user_id }}</span>
        @endif

        <a href="{{ route(ChatMessageController::class, ['tab' => 'all', 'search' => $message->user_id]) }}"
            @class([
                'text-sm rounded-md px-2 py-0.5 hover:underline',
                'bg-red-800 text-white' => $offenses >= 3,
                'bg-slate-600 text-white' => $offenses < 3,
            ])
           title="Flagged messages and names of this player, false positives not counted">
            {{ $offenses }} {{ $offenses === 1 ? 'offense' : 'offenses' }}
        </a>

        @if($host !== null && $host->id !== $message->user_id)
            <span class="text-sm text-slate-500 dark:text-slate-400">
                {{ $isName ? 'checked by' : 'lobby host' }}
                <a href="{{ route('user.details', ['user' => $host->id]) }}" target="_blank" class="underline">{{ $host->last_known_username ?? $host->id }}</a>
            </span>
        @endif

        @if($mute !== null)
            <form method="post" action="{{ route('chat-filter.unmute', ['chatMute' => $mute->id]) }}" class="flex items-center gap-2 text-sm"
                  onsubmit="return confirm('Lift this chat mute now?')">
                @csrf
                <span class="rounded-md px-2 py-0.5 bg-purple-700 text-white" title="{{ $mute->muted_until->toDateTimeString() }}">
                    Chat muted until {{ \App\Services\Moderation\ModerationInbox::formatTime($mute->muted_until) }}
                </span>
                <button type="submit" class="underline text-slate-400 hover:text-white">Unmute</button>
            </form>
        @endif
    </div>

    <div class="bg-slate-200 dark:bg-slate-700 border border-slate-500 rounded-md px-3 py-2 whitespace-pre-wrap break-words text-lg">{{ $message->highlightedMessage() }}</div>

    @if(!empty($message->matches))
        <div class="flex flex-wrap gap-2 text-xs">
            <span class="text-slate-500 dark:text-slate-400">Matched:</span>
            @foreach(collect($message->matches)->unique(fn ($hit) => $hit['language'].'|'.$hit['term']) as $hit)
                <span class="rounded-md border border-slate-500 px-2 py-0.5 font-mono">{{ $hit['term'] }} <span class="text-slate-400">{{ $hit['language'] }}</span></span>
            @endforeach
        </div>
    @endif

    @if($message->handled && $message->consequences)
        <div class="text-sm">
            <span class="text-slate-500 dark:text-slate-400">Consequences:</span>
            <span class="whitespace-pre-wrap">{{ $message->consequences }}</span>
        </div>
    @endif

    @if($actions !== [])
        <div class="flex flex-col gap-1 text-sm border-l-2 border-slate-500 pl-3">
            @foreach($actions as $action)
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-slate-400" title="{{ $action->created_at?->toDateTimeString() }}">{{ $action->created_at?->format('Y-m-d H:i') }}</span>
                    <span class="font-semibold">{{ $action->label() }}</span>
                    @if(!empty($action->details['until']))
                        <span>until {{ \App\Services\Moderation\ModerationInbox::formatTime(\Illuminate\Support\Carbon::parse($action->details['until'])) }}</span>
                    @endif
                    @if(!empty($action->details['ban_id']))
                        <a href="{{ route('user.bans', ['user' => $action->user_id]) }}" target="_blank" class="underline">ban #{{ $action->details['ban_id'] }}</a>
                    @endif
                    @if(!empty($action->details['inbox_message_id']))
                        <a href="{{ route('user.inbox', ['user' => $action->user_id]) }}" target="_blank" class="underline">inbox message sent</a>
                    @endif
                    <span class="text-slate-400">by {{ $action->admin?->last_known_username ?? 'unknown' }}</span>
                </div>
            @endforeach
        </div>
    @endif

    <div class="flex flex-wrap items-center gap-2">
        @if(!$message->handled)
            <x-inputs.button type="button" class="save" href="#handle-{{ $id }}" rel="modal:open">
                Handle
            </x-inputs.button>
        @else
            <form method="post" action="{{ route('chat-filter.reopen', ['message' => $id]) }}">
                @csrf
                <x-inputs.button class="text-sm!">Reopen</x-inputs.button>
            </form>
        @endif

        @if($user !== null)
            <a href="{{ route('user.bans', ['user' => $user->id]) }}" target="_blank">
                <x-inputs.button type="button" class="delete px-2 py-1" title="Bans">
                    <x-icons.hammer class="size-6"/>
                </x-inputs.button>
            </a>
            <a href="{{ route('user.inbox', ['user' => $user->id]) }}" target="_blank">
                <x-inputs.button type="button" class="px-2 py-1" title="Inbox">
                    <x-icons.mail class="size-6"/>
                </x-inputs.button>
            </a>
        @endif

        @if($chat !== [])
            <x-inputs.button type="button" href="#chat-{{ $id }}" rel="modal:open">
                Full chat ({{ count($chat) }})
            </x-inputs.button>
        @elseif($message->match_id !== null)
            <span class="text-sm text-slate-400" title="Chat is stored since the filter rework (13.12.2026) or archived at the end of a match">No chat stored</span>
        @endif

        @if($match !== null)
            <x-inputs.button type="button" href="#match-{{ $id }}" rel="modal:open">
                Match info
            </x-inputs.button>
        @endif
    </div>

    @if($chat !== [])
        <div id="chat-{{ $id }}" class="modal max-w-full!">
            <div class="flex flex-col gap-3">
                <span class="text-xl font-semibold">Chat of match {{ $message->match_id }}</span>
                <span class="text-sm text-slate-400">The flagged message is outlined in red.</span>
                <x-admin.full-chat :lines="$chat" :flagged-user-id="$message->user_id" :flagged-message="$message->message"/>
            </div>
        </div>
    @endif

    @if($match !== null)
        <div id="match-{{ $id }}" class="modal max-w-full!">
            <div class="flex flex-col items-center gap-5">
                <x-admin.match-info :game="$match"/>
            </div>
        </div>
    @endif

    @if(!$message->handled)
        <div id="handle-{{ $id }}" class="modal">
            <form method="post" action="{{ route('chat-filter.handle', ['message' => $id]) }}" class="flex flex-col gap-4">
                @csrf
                <span class="text-xl font-semibold">Handle #{{ $id }}</span>

                <fieldset class="grid grid-cols-2 gap-2">
                    <legend class="mb-2 text-sm text-slate-400">Consequence</legend>
                    @foreach(BadChatMessage::CONSEQUENCES as $value => $label)
                        @continue(!$canBan && str_ends_with($value, '-ban'))
                        <label class="flex items-center gap-2 rounded-md border border-slate-500 px-3 py-2 cursor-pointer has-checked:bg-indigo-700 has-checked:text-white">
                            <input type="radio" name="consequence" value="{{ $value }}" data-consequence required @checked($loop->first)>
                            {{ $label }}
                        </label>
                    @endforeach
                </fieldset>

                <div data-for="warning" class="flex flex-col gap-1 rounded-md border border-slate-500 p-3 text-sm">
                    Sends an official warning to the player's inbox, quoting the {{ $isName ? 'player name' : 'message' }} with the offensive words masked.
                </div>

                <div data-for="chat-mute" class="hidden flex-col gap-2 rounded-md border border-slate-500 p-3 text-sm">
                    <span>Blocks every chat message of the player until the mute ends, and tells them in the inbox.</span>
                    <label class="flex items-center gap-2">
                        Duration
                        <select name="mute_duration" data-duration="mute" class="rounded-md bg-slate-200 dark:bg-slate-700 border border-slate-500 px-3 py-1">
                            @foreach(\App\Http\Requests\Api\Admin\Tools\HandleChatMessageRequest::MUTE_DURATIONS as $value => $label)
                                <option value="{{ $value }}" @selected($value === '24h')>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label data-custom-until="mute" class="hidden">
                        Until ({{ config('app.timezone') }})
                        <input type="datetime-local" name="mute_until" class="rounded-md bg-slate-200 dark:bg-slate-700 border border-slate-500 px-3 py-1">
                    </label>
                </div>

                @if($canBan)
                    <div data-for="temporary-ban permanent-ban" class="hidden flex-col gap-2 rounded-md border border-rose-600 p-3 text-sm">
                        <span>Creates a ban in the ban system. The game shows the reason on its ban screen.</span>
                        <label data-for="temporary-ban" class="hidden items-center gap-2">
                            Duration
                            <select name="ban_duration" data-duration="ban" class="rounded-md bg-slate-200 dark:bg-slate-700 border border-slate-500 px-3 py-1">
                                @foreach(\App\Http\Requests\Api\Admin\Tools\HandleChatMessageRequest::BAN_DURATIONS as $value => $label)
                                    <option value="{{ $value }}" @selected($value === '3d')>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label data-custom-until="ban" class="hidden">
                            Until ({{ config('app.timezone') }})
                            <input type="datetime-local" name="ban_until" class="rounded-md bg-slate-200 dark:bg-slate-700 border border-slate-500 px-3 py-1">
                        </label>
                        <label class="flex flex-col gap-1">
                            Reason (shown to the player)
                            <input type="text" name="ban_reason" maxlength="255" value="{{ \App\Services\Moderation\ChatConsequences::defaultBanReason($message) }}"
                                   class="rounded-md bg-slate-200 dark:bg-slate-700 border border-slate-500 px-3 py-1">
                        </label>
                        <label class="flex items-center gap-2">
                            <x-inputs.checkbox name="confirm_ban" value="1"/>
                            I confirm this ban
                        </label>
                    </div>
                @endif

                <label class="flex flex-col gap-1">
                    <span class="text-sm text-slate-400">Notes (optional, only for moderators)</span>
                    <x-inputs.text-area name="consequences" rows="3" class="w-full!"/>
                </label>

                @if($allowOptions !== [] || $disableOptions !== [])
                    <div data-for="false-positive" class="hidden flex-col gap-2 rounded-md border border-slate-500 p-3">
                        <span class="text-sm text-slate-400">Stop flagging this:</span>
                        @foreach($allowOptions as $value => [$word, $language])
                            <label class="flex items-center gap-2">
                                <x-inputs.checkbox name="allow[]" value="{{ $value }}"/>
                                <span>Add <span class="font-mono">"{{ $word }}"</span> to the allowlist ({{ $language }})</span>
                            </label>
                        @endforeach
                        @foreach($disableOptions as $value => [$term, $language])
                            <label class="flex items-center gap-2">
                                <x-inputs.checkbox name="disable[]" value="{{ $value }}"/>
                                <span>Disable the entry <span class="font-mono">"{{ $term }}"</span> ({{ $language }}) everywhere</span>
                            </label>
                        @endforeach
                    </div>
                @endif

                <div class="flex gap-4 justify-end">
                    <x-inputs.button type="button" href="#close" rel="modal:close">
                        Cancel
                    </x-inputs.button>
                    <x-inputs.button class="create">
                        Mark as handled
                    </x-inputs.button>
                </div>
            </form>
        </div>
    @endif
</div>
