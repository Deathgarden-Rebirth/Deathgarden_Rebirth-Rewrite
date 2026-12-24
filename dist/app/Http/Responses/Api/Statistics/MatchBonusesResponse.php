<?php

namespace App\Http\Responses\Api\Statistics;

/**
 * Public view of the match bonuses for the game's matchmaking screen, and of the seasonal event for its maps.
 * Flat on purpose: the game reads each value by its key, so keys must stay unique and must not be renamed.
 * Multipliers are the ones that apply to a match started now (1 once the bonus has ended).
 */
class MatchBonusesResponse
{
    public function __construct(
        /** true when at least one multiplier is not 1 */
        public bool $active,
        /** true when at least one currency multiplier is not 1 */
        public bool $currencyActive,
        /** true when at least one experience multiplier is not 1 */
        public bool $xpActive,
        /** seconds until the bonus ends, -1 when it has no end time */
        public int $endsIn,
        /** ISO 8601 end time, null when it has no end time */
        public ?string $endsAt,
        public float $iron,
        public float $bloodCells,
        public float $inkCells,
        public float $xpConstructDefeats,
        public float $xpDowning,
        public float $xpDrones,
        public float $xpExecution,
        public float $xpGardenFinale,
        public float $xpHacking,
        public float $xpHunterClose,
        public float $xpResources,
        public float $xpTeamActions,
        /** SeasonalEvent that runs now, null without one: the game shows its decorations by it */
        public ?string $seasonalEvent,
    )
    {
    }
}
