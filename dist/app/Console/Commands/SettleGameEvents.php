<?php

namespace App\Console\Commands;

use App\Enums\Game\GameEventStatus;
use App\Models\Game\Events\GameEvent;
use App\Services\Events\GameEventService;
use Illuminate\Console\Command;

/**
 * Sends the unclaimed rewards of events whose claim period is over to the inboxes of the players.
 */
class SettleGameEvents extends Command
{
    protected $signature = 'game-events:settle';

    protected $description = 'Send unclaimed rewards of finished events to the in-game inbox';

    public function handle(GameEventService $service): int
    {
        $events = GameEvent::whereIn('status', [GameEventStatus::Released, GameEventStatus::Playtest])
            ->whereNull('settled_at')
            ->where('ends_at', '<=', now())
            ->get()
            ->reject(fn (GameEvent $event) => $event->canClaim());

        foreach ($events as $event) {
            $sent = $service->settle($event);
            if ($sent === null)
                $this->warn("{$event->key}: some players could not be handled, they are tried again on the next run.");
            else
                $this->info("{$event->key}: $sent message(s) sent.");
        }

        return self::SUCCESS;
    }
}
