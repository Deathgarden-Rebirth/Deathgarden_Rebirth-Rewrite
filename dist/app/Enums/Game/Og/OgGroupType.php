<?php

namespace App\Enums\Game\Og;

use App\Enums\Game\Faction;

/**
 * EGMGroupTypeEnum of the original Deathgarden client (TheExit_BE.exe 0x142a52ce0 - 0x142a52f50).
 * Bloodharvest uses RunnerGroupA-F / HunterGroupA-D instead, see ItemGroupType.
 */
enum OgGroupType: string
{
    case PlayerProgression = 'PlayerProgression';
    case HunterProgression = 'HunterProgression';
    case RunnerProgression = 'RunnerProgression';
    case PlayerMetadata = 'PlayerMetadata';
    case RunnerMetadata = 'RunnerMetadata';
    case HunterMetadata = 'HunterMetadata';
    case TheHartHunterGroup = 'TheHartHunterGroup';
    case InquisitorHunterGroup = 'InquisitorHunterGroup';
    case ThePoacherHunterGroup = 'ThePoacherHunterGroup';
    case SawbonesRunnerGroup = 'SawbonesRunnerGroup';
    case BiometricRunnerGroup = 'BiometricRunnerGroup';
    case InsightRunnerGroup = 'InsightRunnerGroup';
    case HoarderRunnerGroup = 'HoarderRunnerGroup';
    case GhostRunnerGroup = 'GhostRunnerGroup';

    public function isCharacterGroup(): bool
    {
        return str_ends_with($this->value, 'HunterGroup') || str_ends_with($this->value, 'RunnerGroup');
    }

    public function isFactionProgression(): bool
    {
        return $this === self::HunterProgression || $this === self::RunnerProgression;
    }

    /** Groups returned in progressionGroups (they carry level/experience). */
    public function hasProgression(): bool
    {
        return $this->isCharacterGroup() || $this->isFactionProgression() || $this === self::PlayerProgression;
    }

    /** Groups returned in metadataGroups (they carry client-owned metadata). */
    public function hasMetadata(): bool
    {
        return $this->isCharacterGroup()
            || in_array($this, [self::PlayerMetadata, self::HunterMetadata, self::RunnerMetadata], true);
    }

    public function faction(): Faction
    {
        return match (true) {
            str_contains($this->value, 'Hunter') => Faction::Hunter,
            str_contains($this->value, 'Runner') => Faction::Runner,
            default => Faction::None,
        };
    }
}
