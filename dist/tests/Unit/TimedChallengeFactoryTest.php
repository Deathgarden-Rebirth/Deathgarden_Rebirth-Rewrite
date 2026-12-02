<?php

use App\Classes\Factory\TimedChallengeFactory;

test('all timed challenge blueprint paths are loadable object paths', function () {
    foreach (TimedChallengeFactory::allPools() as $poolName => $pool) {
        foreach (array_keys($pool) as $path) {
            expect(TimedChallengeFactory::isValidBlueprintPath($path))
                ->toBeTrue("Malformed blueprint path in {$poolName}: {$path}");
        }
    }
});

test('malformed blueprint paths are detected', function (string $path) {
    expect(TimedChallengeFactory::isValidBlueprintPath($path))->toBeFalse();
})->with([
    'trailing dot' => '/Game/Challenges/Progression/General/Challenge_Heal_Runner.Challenge_Heal_Runner.',
    'name mismatch' => '/Game/Challenges/Challenge_JustPlay.Challenge_Other',
    'missing object name' => '/Game/Challenges/Challenge_JustPlay',
    'not under /Game' => 'Challenges/Challenge_JustPlay.Challenge_JustPlay',
]);

test('completion values are positive', function () {
    foreach (TimedChallengeFactory::allPools() as $poolName => $pool) {
        foreach ($pool as $path => $value) {
            expect($value)->toBeGreaterThan(0, "{$poolName}: {$path}");
        }
    }
});
