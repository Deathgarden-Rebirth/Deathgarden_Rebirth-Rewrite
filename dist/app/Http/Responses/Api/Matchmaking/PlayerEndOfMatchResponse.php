<?php

namespace App\Http\Responses\Api\Matchmaking;

use App\Enums\Game\Characters;
use App\Enums\Game\Faction;
use App\Enums\Game\ItemGroupType;
use App\Http\Requests\Api\Matchmaking\ExperienceEvent;
use App\Http\Responses\Api\Player\ProgressionGroup;
use App\Http\Responses\Api\Player\Purchase\WalletEntry;
use App\Models\Game\CharacterData;
use App\Models\User\PlayerData;
use JsonSerializable;

class PlayerEndOfMatchResponse
{
    /**
     * @var ProgressionGroup[]
     */
    public array $initialExperienceProgressions = [];

    /**
     * @var ProgressionGroup[]
     */
    public array $newExperienceProgressions = [];

    public array $totalEarnedCurrency = [];

    /** @var ExperienceEvent[] */
    public array $events = [];

    public array $wallet;

    public function addInitialExperienceProgressions(PlayerData $playerData, Faction $faction, CharacterData $characterData): void {
        $playerProgression = ProgressionGroup::makeProgressionFromFaction($faction->getGroupType(), $playerData);
        $playerProgression->objectId = ItemGroupType::PlayerProgression;
        $playerProgression->formatForPlayerEndOfMatch = true;
        $this->initialExperienceProgressions[] = $playerProgression;

        $characterProgression = ProgressionGroup::makeProgressionFromCharacter($characterData);
        $characterProgression->objectId = $faction->getGroupType();
        $characterProgression->formatForPlayerEndOfMatch = true;
        $this->initialExperienceProgressions[] = $characterProgression;
    }

    public function addNewExperienceProgressions(PlayerData $playerData, Faction $faction, CharacterData $characterData): void {
        $playerProgression = ProgressionGroup::makeProgressionFromFaction($faction->getGroupType(), $playerData);
        $playerProgression->objectId = ItemGroupType::PlayerProgression;
        $playerProgression->formatForPlayerEndOfMatch = true;
        $this->newExperienceProgressions[] = $playerProgression;

        $characterProgression = ProgressionGroup::makeProgressionFromCharacter($characterData);
        $characterProgression->objectId = $faction->getGroupType();
        $characterProgression->formatForPlayerEndOfMatch = true;
        $this->newExperienceProgressions[] = $characterProgression;
    }
}
