<?php

namespace App\Enums\Game;

use App\Models\Admin\MatchBonusSchedule;
use Carbon\CarbonInterface;

enum ExperienceEventType: string
{
    case CompletedChallenges = 'CompletedChallenges';
    case ConstructDefeats = 'ConstructDefeats';
    case Downing = 'Downing';
    case Drones = 'Drones';
    case Execution = 'Execution';
    case GardenFinale = 'GardenFinale';
    case Hacking = 'Hacking';
    case HunterClose = 'HunterClose';
    case Resources = 'Resources';
    case TeamActions = 'TeamActions';

    /**
     * @param CarbonInterface|null $matchStart when the match started: a match started before a bonus ended keeps that bonus
     */
    public function getMultiplier(?CarbonInterface $matchStart = null): float {
        return MatchBonusSchedule::experienceMultiplier($this, $matchStart);
    }
}
