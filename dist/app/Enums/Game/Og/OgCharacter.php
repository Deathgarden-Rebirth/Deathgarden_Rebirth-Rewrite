<?php

namespace App\Enums\Game\Og;

/**
 * EGMCharacter of the original Deathgarden client.
 */
enum OgCharacter: string
{
    case DefaultHunter = 'DefaultHunter';
    case DefaultRunner = 'DefaultRunner';
    case TheHartHunter = 'TheHartHunter';
    case InquisitorHunter = 'InquisitorHunter';
    case ThePoacherHunter = 'ThePoacherHunter';
    case SawbonesRunner = 'SawbonesRunner';
    case BiometricRunner = 'BiometricRunner';
    case InsightRunner = 'InsightRunner';
    case HoarderRunner = 'HoarderRunner';
    case GhostRunner = 'GhostRunner';

    public function group(): ?OgGroupType
    {
        return OgGroupType::tryFrom($this->value.'Group');
    }
}
