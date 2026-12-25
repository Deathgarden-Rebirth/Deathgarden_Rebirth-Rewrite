<?php

namespace App\Models\Admin;

use App\Models\AbstractFileBasedModel;

class MatchmakingSettings extends AbstractFileBasedModel
{
    const FILE_NAME = 'matchmakingSettings';

    const CACHE_DURATION = 86400;

    /**
     * How long the matchmaking should wait when only one 1v4 or 1v5 could be made before actually making it.
     */
    public int $matchWaitingTime = 10;

    /**
     * Map vote: when on, the players of a found match vote on the map before the Hunter opens the lobby.
     * When off, matches start the way they did before.
     */
    public bool $mapVoteEnabled = false;

    /**
     * Seconds the players have to vote. The vote closes earlier when every player is ready.
     */
    public int $mapVoteDuration = 20;

    /**
     * How many votes the vote of the Hunter counts as. The Hunter is alone against the Scavengers.
     */
    public float $mapVoteHunterWeight = 1.5;

    /**
     * Seconds the result is shown before the match starts. The game needs them for the draw on screen.
     */
    public int $mapVoteResultTime = 8;

    protected static function getDefault(): ?static
    {
        return new static();
    }
}