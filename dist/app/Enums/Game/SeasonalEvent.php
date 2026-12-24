<?php

namespace App\Enums\Game;

/**
 * Seasonal events the game has content for (decorations, night view, fireworks, own match map).
 * The value is what the game compares the "seasonalEvent" of /api/match-bonuses with, so it must not be renamed.
 */
enum SeasonalEvent: string
{
    case LunarNewYear = 'LunarNewYear';

    public function label(): string
    {
        return match ($this) {
            self::LunarNewYear => 'Lunar New Year',
        };
    }
}
