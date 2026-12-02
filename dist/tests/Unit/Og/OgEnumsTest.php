<?php

use App\Enums\Game\Faction;
use App\Enums\Game\Og\OgCharacter;
use App\Enums\Game\Og\OgGroupType;

it('has exactly the OG client group ids', function () {
    expect(array_column(OgGroupType::cases(), 'value'))->toEqualCanonicalizing([
        'PlayerProgression', 'HunterProgression', 'RunnerProgression',
        'PlayerMetadata', 'RunnerMetadata', 'HunterMetadata',
        'TheHartHunterGroup', 'InquisitorHunterGroup', 'ThePoacherHunterGroup',
        'SawbonesRunnerGroup', 'BiometricRunnerGroup', 'InsightRunnerGroup', 'HoarderRunnerGroup', 'GhostRunnerGroup',
    ]);
});

it('splits OG groups into progression and metadata groups', function () {
    expect(OgGroupType::TheHartHunterGroup->hasProgression())->toBeTrue()
        ->and(OgGroupType::TheHartHunterGroup->hasMetadata())->toBeTrue()
        ->and(OgGroupType::HunterProgression->hasProgression())->toBeTrue()
        ->and(OgGroupType::HunterProgression->hasMetadata())->toBeFalse()
        ->and(OgGroupType::RunnerMetadata->hasMetadata())->toBeTrue()
        ->and(OgGroupType::RunnerMetadata->hasProgression())->toBeFalse()
        ->and(OgGroupType::PlayerProgression->hasProgression())->toBeTrue();
});

it('maps OG groups to their faction', function () {
    expect(OgGroupType::ThePoacherHunterGroup->faction())->toBe(Faction::Hunter)
        ->and(OgGroupType::GhostRunnerGroup->faction())->toBe(Faction::Runner)
        ->and(OgGroupType::PlayerMetadata->faction())->toBe(Faction::None);
});

it('maps every playable OG character to its group', function () {
    foreach (OgCharacter::cases() as $character) {
        $group = $character->group();
        if (str_starts_with($character->value, 'Default'))
            expect($group)->toBeNull();
        else
            expect($group)->not->toBeNull()->and($group->isCharacterGroup())->toBeTrue();
    }
});
