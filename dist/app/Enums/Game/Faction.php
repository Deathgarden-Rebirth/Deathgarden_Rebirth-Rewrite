<?php

namespace App\Enums\Game;

enum Faction: string
{
    case None = 'None';
    case Hunter = 'Hunter';
    case Runner = 'Runner';
    case Emcee = 'Emcee';

    /**
     * @return array<Runner|Hunter>
     */
    public function getCharacterList(): array {
        return match ($this) {
            self::Hunter => [
                Hunter::Inquisitor,
                Hunter::Stalker,
                Hunter::Poacher,
                Hunter::Mass,
                Hunter::BountyHunter,
            ],
            self::Runner => [
                Runner::Smoke,
                Runner::Dash,
                Runner::Switch,
                Runner::Ghost,
                Runner::Sawbones,
                Runner::Ink,
                Runner::Runner,
                Runner::Skandi,
            ],
            default => [],
        };
    }

    public function getGroupType(): ItemGroupType {
        return match ($this) {
            self::Hunter => ItemGroupType::HunterProgression,
            self::Runner => ItemGroupType::RunnerProgression,
            default => ItemGroupType::None,
        };
    }
}
