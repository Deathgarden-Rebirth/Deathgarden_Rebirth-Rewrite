<?php

namespace App\Enums\Game;

enum ItemGroupType: string
{
    case None = '';
    case RunnerProgression = 'RunnerProgression';
    case RunnerSawbones = 'RunnerGroupA';
    case RunnerInked = 'RunnerGroupB';
    case RunnerGhost = 'RunnerGroupC';
    case RunnerSwitch = 'RunnerGroupD';
    case RunnerFog = 'RunnerGroupE';
    case RunnerDash = 'RunnerGroupF';
    case RunnerRunner = 'RunnerGroupG';
    case RunnerSkandi = 'RunnerGroupH';

    case HunterProgression = 'HunterProgression';
    case HunterStalker = 'HunterGroupA';
    case HunterInquisitor = 'HunterGroupB';
    case HunterPoacher = 'HunterGroupC';
    case HunterVeteran = 'HunterGroupD';
    case HunterBountyHunter = 'HunterGroupE';

    // Not used by game but needed for InitOrGetGroups
    case PlayerProgression = 'PlayerProgression';

    public function getCharacter(): Characters|false
    {
        return match ($this) {
            ItemGroupType::RunnerSawbones => Characters::Sawbones,
            ItemGroupType::RunnerInked => Characters::Ink,
            ItemGroupType::RunnerGhost => Characters::Ghost,
            ItemGroupType::RunnerSwitch => Characters::Switch,
            ItemGroupType::RunnerFog => Characters::Smoke,
            ItemGroupType::RunnerDash => Characters::Dash,
            ItemGroupType::RunnerRunner => Characters::Runner,
            ItemGroupType::RunnerSkandi => Characters::Skandi,

            ItemGroupType::HunterStalker => Characters::Stalker,
            ItemGroupType::HunterInquisitor => Characters::Inquisitor,
            ItemGroupType::HunterPoacher => Characters::Poacher,
            ItemGroupType::HunterVeteran => Characters::Mass,
            ItemGroupType::HunterBountyHunter => Characters::BountyHunter,
            default => false,
        };
    }
}
