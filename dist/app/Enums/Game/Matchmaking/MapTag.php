<?php

namespace App\Enums\Game\Matchmaking;

/**
 * The tag on a map's vote card. The value is what the game gets, so it must not be renamed.
 */
enum MapTag: string
{
    case New = 'new';
    case Reworked = 'reworked';
    case Bonus = 'bonus';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New map',
            self::Reworked => 'Reworked map',
            self::Bonus => 'Bonus',
        };
    }
}
