<?php

namespace App\Enums\Game;

use App\Models\Admin\ExperienceMultipliers;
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
     * The multiplier set in the match configuration, whether or not the bonus has ended.
     */
    public static function getConfiguredMultiplier(self $type): float {
        return ExperienceMultipliers::get()->getEventTypeMultiplier($type);
    }

    /**
     * @param CarbonInterface|null $matchStart when the match started; the bonus applies to matches started before its end time
     */
    public function getMultiplier(?CarbonInterface $matchStart = null): float {
        $experienceMultipliers = ExperienceMultipliers::get();

        return MatchBonusSchedule::effective($experienceMultipliers->getEventTypeMultiplier($this), $matchStart);
    }
}
