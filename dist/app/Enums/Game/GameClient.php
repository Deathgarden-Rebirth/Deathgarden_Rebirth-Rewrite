<?php

namespace App\Enums\Game;

enum GameClient: string
{
    case Bloodharvest = 'bh';
    case Og = 'og';

    public static function current(): GameClient
    {
        return static::tryFrom((string) config('game.client', 'bh')) ?? static::Bloodharvest;
    }

    public static function isOg(): bool
    {
        return static::current() === static::Og;
    }
}
