<?php

namespace App\Http\Requests\Api\Matchmaking;

use App\Enums\Game\ExperienceEventType;
use App\Http\Responses\Api\General\Reward;
use App\Http\Responses\Api\Player\ProgressionGroup;

class ExperienceEvent
{
    /**
     * @param ExperienceEventType $type
     * @param int $amount
     * @param ?ProgressionGroup $newExperienceProgression
     * @param Reward[] $rewards
     */
    public function __construct(
        public ExperienceEventType $type,
        public int $amount,
        public ?ProgressionGroup $newExperienceProgression = null,
        public array $rewards = [],
    )
    {

    }
}
