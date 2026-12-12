<?php

namespace App\Http\Responses\Api\Statistics;

use JsonSerializable;

class OnlinePlayersResponse
{
    public function __construct(
        public int $queuedRunners,
        public int $queuedHunters,
        public int $inGamePlayers,
        /** Players whose game sent a richPresence heartbeat recently (in the menus, in queue or in a match) */
        public int $onlinePlayers = 0,
    )
    {
    }
}