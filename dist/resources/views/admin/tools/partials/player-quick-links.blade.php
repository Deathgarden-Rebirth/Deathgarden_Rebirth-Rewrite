{{-- Links to everything about a player, used by Reports and Users --}}
<div class="flex items-center gap-0.5">
    <a href="{{ route('user.details', ['user' => $userId]) }}" class="{{ $iconLink }}" title="Player page" aria-label="Player page">
        <x-icons.user-details class="size-4"/>
    </a>
    <a href="{{ route('user.inbox', ['user' => $userId]) }}" class="{{ $iconLink }}" title="Inbox" aria-label="Inbox">
        <x-icons.mail class="size-4"/>
    </a>
    @if($canMail)
        <a href="{{ route(\App\Http\Controllers\Web\Admin\Tools\InboxMailerController::class, ['users' => [$userId]]) }}" class="{{ $iconLink }}" title="Send a message" aria-label="Send a message">
            <x-icons.arrow-return-left class="size-4 -scale-x-100"/>
        </a>
    @endif
    @if($canChat)
        <a href="{{ route(\App\Http\Controllers\Web\Admin\Tools\ChatMessageController::class, ['tab' => 'all', 'search' => $userId]) }}" class="{{ $iconLink }}" title="Chat cases" aria-label="Chat cases">
            <x-icons.chat class="size-4"/>
        </a>
    @endif
    @if($canBan)
        <a href="{{ route('user.bans', ['user' => $userId]) }}" class="{{ $iconLink }} hover:bg-rose-500/15! hover:text-rose-300!" title="Bans" aria-label="Bans">
            <x-icons.hammer class="size-4"/>
        </a>
    @endif
</div>
