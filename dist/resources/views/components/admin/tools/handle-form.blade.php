@props([
    'modalId',
    'action',
    'title',
    'warningText',
    'banReason',
    // value "language|text" => [text, language]
    'allowOptions' => [],
    // value "language|entry" => [entry, language]
    'disableOptions' => [],
])

@php
    use App\Http\Requests\Api\Admin\Tools\HandleChatMessageRequest;
    use App\Models\Admin\BadChatMessage;

    $canBan = auth()->user()?->can(\App\Enums\Auth\Permissions::USER_BANS->value) ?? false;
    $select = 'rounded-md bg-slate-200 dark:bg-slate-700 border border-slate-500 px-3 py-1';
@endphp

<div id="{{ $modalId }}" class="modal">
    <form method="post" action="{{ $action }}" class="flex flex-col gap-4">
        @csrf
        <span class="text-xl font-semibold">{{ $title }}</span>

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
            {{ $warningText }}
        </div>

        <div data-for="chat-mute" class="hidden flex-col gap-2 rounded-md border border-slate-500 p-3 text-sm">
            <span>Blocks every chat message of the player until the mute ends, and tells them in the inbox.</span>
            <label class="flex items-center gap-2">
                Duration
                <select name="mute_duration" data-duration="mute" class="{{ $select }}">
                    @foreach(HandleChatMessageRequest::MUTE_DURATIONS as $value => $label)
                        <option value="{{ $value }}" @selected($value === '24h')>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label data-custom-until="mute" class="hidden">
                Until ({{ config('app.timezone') }})
                <input type="datetime-local" name="mute_until" class="{{ $select }}">
            </label>
        </div>

        @if($canBan)
            <div data-for="temporary-ban permanent-ban" class="hidden flex-col gap-2 rounded-md border border-rose-600 p-3 text-sm">
                <span>Creates a ban in the ban system. The game shows the reason on its ban screen.</span>
                <label data-for="temporary-ban" class="hidden items-center gap-2">
                    Duration
                    <select name="ban_duration" data-duration="ban" class="{{ $select }}">
                        @foreach(HandleChatMessageRequest::BAN_DURATIONS as $value => $label)
                            <option value="{{ $value }}" @selected($value === '3d')>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label data-custom-until="ban" class="hidden">
                    Until ({{ config('app.timezone') }})
                    <input type="datetime-local" name="ban_until" class="{{ $select }}">
                </label>
                <label class="flex flex-col gap-1">
                    Reason (shown to the player)
                    <input type="text" name="ban_reason" maxlength="255" value="{{ $banReason }}" class="{{ $select }}">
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
                <span class="text-sm text-slate-400">Stop flagging this (pick per word):</span>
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
