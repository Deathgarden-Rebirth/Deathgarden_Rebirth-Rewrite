@props([
    'case',
    'previousCases' => 0,
    'match' => null,
    'map' => null,
    'chat' => [],
    'mute' => null,
])

@php
    use App\Http\Controllers\Web\Admin\Tools\ChatMessageController;
    use App\Models\Admin\BadChatMessage;
    use App\Services\Moderation\ChatConsequences;
    use App\Services\Moderation\ModerationInbox;
    use App\Services\Moderation\ProfanityCategory;

    /** @var \App\Models\Admin\ChatFilterCase $case */
    /** @var ?\App\Models\Admin\Archive\ArchivedGame $match */
    /** @var ?\App\Models\Game\Moderation\ChatMute $mute */

    $id = $case->id;
    $user = $case->user;
    $host = $case->hostUser;
    $messages = $case->messages;

    $allowOptions = $disableOptions = [];
    foreach ($case->terms ?? [] as $term) {
        if ($term['text'] !== '') {
            $allowOptions[$term['language'].'|'.$term['text']] = [$term['text'], $term['language']];
        }
        $disableOptions[$term['language'].'|'.$term['term']] = [$term['term'], $term['language']];
    }
@endphp

<div @class([
    'bg-slate-300 dark:bg-slate-800 border rounded-xl p-4 flex flex-col gap-3',
    'dark:border-slate-500' => $case->handled,
    'border-l-4 border-l-red-600 dark:border-slate-500 dark:border-l-red-600' => !$case->handled && $case->category === 'slur',
    'border-l-4 border-l-orange-500 dark:border-slate-500 dark:border-l-orange-500' => !$case->handled && $case->category !== 'slur',
])>
    <div class="flex flex-wrap items-center gap-2 text-sm">
        <span class="rounded-md px-2 py-0.5 bg-slate-500 text-white">Case #{{ $id }}</span>
        @forelse($case->categoryEnums() as $category)
            <span class="rounded-md px-2 py-0.5 {{ BadChatMessage::badgeClass($category) }}">{{ $category->label() }}</span>
        @empty
            <span class="rounded-md px-2 py-0.5 bg-slate-600 text-white" title="Flagged before the filter stored what matched">Old filter</span>
        @endforelse
        <span class="font-semibold">{{ $case->hit_count }} blocked {{ $case->hit_count === 1 ? 'message' : 'messages' }}</span>
        <span class="text-slate-500 dark:text-slate-400" title="Match over (case opened) {{ $case->opened_at?->toDateTimeString() }}">
            {{ $case->opened_at?->diffForHumans() }}
        </span>

        <span class="ml-auto">
            @if($case->handled)
                <span class="inline-flex items-center gap-1 rounded-md px-2 py-0.5 bg-green-700 text-white">
                    <x-icons.checkmark class="size-4"/>
                    {{ BadChatMessage::CONSEQUENCES[$case->consequence] ?? 'Handled' }}
                </span>
                <span class="text-slate-400">by {{ $case->handledBy?->last_known_username ?? 'unknown' }}</span>
            @else
                <span class="rounded-md px-2 py-0.5 bg-yellow-300 text-black">Open</span>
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
            <span class="text-slate-400">Unknown player {{ $case->user_id }}</span>
        @endif

        <a href="{{ route(ChatMessageController::class, ['tab' => 'all', 'search' => $case->user_id]) }}"
            @class([
                'text-sm rounded-md px-2 py-0.5 hover:underline',
                'bg-red-800 text-white' => $previousCases >= 3,
                'bg-slate-600 text-white' => $previousCases < 3,
            ])
           title="Cases of this player, false positives not counted">
            {{ $previousCases }} {{ $previousCases === 1 ? 'case' : 'cases' }}
        </a>

        <span class="text-sm text-slate-500 dark:text-slate-400">
            Match <span class="font-mono" title="{{ $case->match_id }}">{{ \Illuminate\Support\Str::limit((string) $case->match_id, 8, '') }}</span>
            @if($map) · {{ $map }} @endif
            @if($match?->match_configuration) · {{ $match->match_configuration }} @endif
            @if($case->first_hit_at) · {{ $case->first_hit_at->format('Y-m-d H:i') }}–{{ $case->last_hit_at?->format('H:i') }} @endif
            @if($host !== null && $host->id !== $case->user_id)
                · host <a href="{{ route('user.details', ['user' => $host->id]) }}" target="_blank" class="underline">{{ $host->last_known_username ?? $host->id }}</a>
            @endif
        </span>

        @if($mute !== null)
            <form method="post" action="{{ route('chat-filter.unmute', ['chatMute' => $mute->id]) }}" class="flex items-center gap-2 text-sm"
                  onsubmit="return confirm('Lift this chat mute now?')">
                @csrf
                <span class="rounded-md px-2 py-0.5 bg-purple-700 text-white">Chat muted until {{ ModerationInbox::formatTime($mute->muted_until) }}</span>
                <button type="submit" class="underline text-slate-400 hover:text-white">Unmute</button>
            </form>
        @endif
    </div>

    @if(!empty($case->terms))
        <div class="flex flex-wrap gap-2">
            @foreach($case->terms as $term)
                @php $termCategory = ProfanityCategory::tryFrom($term['category']) ?? ProfanityCategory::Insult; @endphp
                <span class="rounded-md px-2 py-0.5 font-mono {{ BadChatMessage::badgeClass($termCategory) }}" title="Entry {{ $term['term'] }} ({{ $term['language'] }})">
                    {{ $term['text'] !== '' ? $term['text'] : $term['term'] }}@if($term['count'] > 1) ×{{ $term['count'] }}@endif
                </span>
            @endforeach
        </div>
    @endif

    <details>
        <summary class="cursor-pointer text-sm text-slate-400">Blocked messages ({{ $messages->count() }})</summary>
        <div class="mt-2 flex flex-col gap-1">
            @foreach($messages as $line)
                <div class="flex items-start gap-3 rounded-md bg-slate-200 dark:bg-slate-700 px-3 py-1">
                    <span class="shrink-0 w-20 text-sm tabular-nums text-slate-400" title="{{ $line->created_at?->toDateTimeString() }}">{{ $line->created_at?->format('H:i:s') }}</span>
                    <span class="grow whitespace-pre-wrap break-words">{{ $line->highlightedMessage() }}</span>
                </div>
            @endforeach
        </div>
    </details>

    @if($case->handled && $case->consequences)
        <div class="text-sm">
            <span class="text-slate-500 dark:text-slate-400">Consequences:</span>
            <span class="whitespace-pre-wrap">{{ $case->consequences }}</span>
        </div>
    @endif

    @if($case->actions->isNotEmpty())
        <div class="flex flex-col gap-1 text-sm border-l-2 border-slate-500 pl-3">
            @foreach($case->actions as $action)
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-slate-400" title="{{ $action->created_at?->toDateTimeString() }}">{{ $action->created_at?->format('Y-m-d H:i') }}</span>
                    <span class="font-semibold">{{ $action->label() }}</span>
                    @if(!empty($action->details['until']))
                        <span>until {{ ModerationInbox::formatTime(\Illuminate\Support\Carbon::parse($action->details['until'])) }}</span>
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
        @if(!$case->handled)
            <x-inputs.button type="button" class="save" href="#case-{{ $id }}" rel="modal:open">
                Handle case
            </x-inputs.button>
        @else
            <form method="post" action="{{ route('chat-filter.case.reopen', ['case' => $id]) }}">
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
            <x-inputs.button type="button" href="#case-chat-{{ $id }}" rel="modal:open">
                Full chat ({{ count($chat) }})
            </x-inputs.button>
        @else
            <span class="text-sm text-slate-400">No chat stored</span>
        @endif

        @if($match !== null)
            <x-inputs.button type="button" href="#case-match-{{ $id }}" rel="modal:open">
                Match info
            </x-inputs.button>
        @endif
    </div>

    @if($chat !== [])
        <div id="case-chat-{{ $id }}" class="modal max-w-full!">
            <div class="flex flex-col gap-3">
                <span class="text-xl font-semibold">Chat of match {{ $case->match_id }}</span>
                <span class="text-sm text-slate-400">The blocked messages of {{ $user?->last_known_username ?? 'this player' }} are outlined in red.</span>
                <x-admin.full-chat :lines="$chat" :flagged-user-id="$case->user_id" :flagged-messages="$messages->pluck('message')->all()"/>
            </div>
        </div>
    @endif

    @if($match !== null)
        <div id="case-match-{{ $id }}" class="modal max-w-full!">
            <div class="flex flex-col items-center gap-5">
                <x-admin.match-info :game="$match"/>
            </div>
        </div>
    @endif

    @if(!$case->handled)
        <x-admin.tools.handle-form
            :modal-id="'case-'.$id"
            :action="route('chat-filter.case.handle', ['case' => $id])"
            :title="'Handle case #'.$id.' ('.$case->hit_count.' blocked)'"
            warning-text="Sends one official warning to the player's inbox for this match, listing the blocked words masked with counts."
            :ban-reason="ChatConsequences::defaultBanReason($case)"
            :allow-options="$allowOptions"
            :disable-options="$disableOptions"
        />
    @endif
</div>
