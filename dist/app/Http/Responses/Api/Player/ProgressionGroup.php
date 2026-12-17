<?php

namespace App\Http\Responses\Api\Player;

use App\Enums\Game\Faction;
use App\Enums\Game\ItemGroupType;
use App\Models\Game\CharacterData;
use App\Models\User\PlayerData;
use JsonSerializable;

class ProgressionGroup implements JsonSerializable
{
    public ?int $version = null;

    public ItemGroupType $objectId;

    public int $level;

    public int $currentExperience;

    public int $experienceToReach;

    public bool $formatForPlayerEndOfMatch = false;

    public static function makeProgressionFromFaction(Faction|ItemGroupType $faction, PlayerData $playerData): ProgressionGroup {
        if($faction instanceof Faction) {
            $faction = $faction->getGroupType();
        }

        $group = new static();

        $group->version = $playerData->readout_version;
        $group->objectId = $faction;

        $group->level = match ($faction) {
            ItemGroupType::RunnerProgression => $playerData->runner_faction_level,
            ItemGroupType::HunterProgression => $playerData->hunter_faction_level,
            default => 1,
        };

        $group->currentExperience = match ($faction) {
            ItemGroupType::RunnerProgression => $playerData->runner_faction_experience,
            ItemGroupType::HunterProgression => $playerData->hunter_faction_experience,
            default => 0,
        };
        $group->experienceToReach = PlayerData::getRemainingFactionExperience($group->level);

        return $group;
    }

    public static function makeProgressionFromCharacter(CharacterData $characterData): ProgressionGroup {
        $group = new static();

        $group->version = $characterData->readout_version;
        $group->objectId = $characterData->character->getgroup();
        $group->level = $characterData->level;
        $group->currentExperience = $characterData->experience;
        $group->experienceToReach = CharacterData::getExperienceForLevel($group->level);

        return $group;
    }

    public function jsonSerialize(): mixed
    {
        if($this->formatForPlayerEndOfMatch) {
            $data = [
                'objectId' => $this->objectId,
                'schemaVersion' => 1,
                'level' => $this->level,
                'experienceToReach' => $this->experienceToReach,
                'currentExperience' => $this->currentExperience,
            ];
        }
        else {
            $data = [
                'objectId' => $this->objectId,
                'schemaVersion' => 1,
                'data' => [
                    'experience' => [
                        'level' => $this->level,
                        'experienceToReach' => $this->experienceToReach,
                        'currentExperience' => $this->currentExperience,
                    ],
                    'metadata' => [],
                ]
            ];
        }

        if(isset($this->version)) {
            $data['schemaVersion'] = $this->version;
        }

        return $data;
    }
}
