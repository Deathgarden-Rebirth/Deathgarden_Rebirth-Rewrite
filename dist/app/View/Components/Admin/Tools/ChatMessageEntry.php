<?php

namespace App\View\Components\Admin\Tools;

use App\Models\Admin\Archive\ArchivedGame;
use App\Models\Admin\BadChatMessage;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class ChatMessageEntry extends Component
{
    /**
     * @param  int  $offenses  Flagged messages and names of this player, false positives not counted.
     * @param  array  $chat  Full chat of the match, from MatchChatHistory.
     */
    public function __construct(
        public BadChatMessage $message,
        public int $offenses = 0,
        public ?ArchivedGame $match = null,
        public array $chat = [],
    ) {}

    /**
     * Get the view / contents that represent the component.
     */
    public function render(): View|Closure|string
    {
        return view('components.admin.tools.chat-message-entry');
    }
}
