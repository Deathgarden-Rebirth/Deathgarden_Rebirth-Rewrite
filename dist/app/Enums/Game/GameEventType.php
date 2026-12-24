<?php

namespace App\Enums\Game;

/**
 * How the rewards of an event are unlocked.
 */
enum GameEventType: string
{
    // Experience from matches fills the track (event pass)
    case Xp = 'xp';

    // Every completed event challenge unlocks the next reward
    case Challenges = 'challenges';

    public function label(): string
    {
        return match ($this) {
            self::Xp => 'Event pass',
            self::Challenges => 'Challenges',
        };
    }
}
