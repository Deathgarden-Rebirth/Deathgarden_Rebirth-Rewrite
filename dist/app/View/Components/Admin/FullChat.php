<?php

namespace App\View\Components\Admin;

use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class FullChat extends Component
{
    /**
     * @param  list<array{time: \Illuminate\Support\Carbon, userId: ?string, user: ?\App\Models\User\User, message: string, blocked: ?bool}>  $lines
     *     From MatchChatHistory.
     * @param  ?string  $flaggedUserId  Lines of this player with $flaggedMessage (or one of $flaggedMessages) are highlighted.
     * @param  list<string>  $flaggedMessages
     */
    public function __construct(
        public array $lines,
        public ?string $flaggedUserId = null,
        public ?string $flaggedMessage = null,
        public array $flaggedMessages = [],
    ) {}

    public function isFlagged(array $line): bool
    {
        return $this->flaggedUserId !== null
            && $line['userId'] === $this->flaggedUserId
            && ($line['message'] === $this->flaggedMessage || in_array($line['message'], $this->flaggedMessages, true));
    }

    public function render(): View|Closure|string
    {
        return view('components.admin.full-chat');
    }
}
