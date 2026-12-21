<?php

namespace App\Classes\Factory;

use App\Enums\Game\ChallengeType;
use App\Enums\Game\Faction;
use App\Enums\Game\RewardType;
use App\Exceptions\TimedChallengeFactoryException;
use App\Http\Responses\Api\General\Reward;
use App\Models\Game\TimedChallenge;
use Illuminate\Support\Carbon;

abstract class TimedChallengeFactory
{
    const AVAILABLE_DAILY_RUNNER = [
        '/Game/Challenges/Weekly/Challenge_BleedOut_RunnerWeekly.Challenge_BleedOut_RunnerWeekly' => 1,
        '/Game/Challenges/Challenge_JustPlay.Challenge_JustPlay' => 1,
        '/Game/Challenges/Challenge_Deliver_Runner.Challenge_Deliver_Runner' => 15,
        '/Game/Challenges/Weekly/Challenge_Shields_RunnerWeekly.Challenge_Shields_RunnerWeekly' => 5,
        '/Game/Challenges/Progression/General/Challenge_Heal_Runner.Challenge_Heal_Runner' => 100,
        '/Game/Challenges/Progression/General/Challenge_Evade_Runner.Challenge_Evade_Runner' => 25,
    ] ;

    const AVAILABLE_DAILY_HUNTER = [
        '/Game/Challenges/Challenge_JustPlay.Challenge_JustPlay' => 1,
        '/Game/Challenges/Weekly/Challenge_DroneActivation_HunterWeekly.Challenge_DroneActivation_HunterWeekly' => 5,
        '/Game/Challenges/Challenge_Down_Hunter.Challenge_Down_Hunter' => 3,
        '/Game/Challenges/Weekly/Challenge_InDenial_HunterWeekly.Challenge_InDenial_HunterWeekly' => 3,
    ];

    const AVAILABLE_WEEKLY_RUNNER = [
        '/Game/Challenges/Weekly/Challenge_BleedOut_RunnerWeekly.Challenge_BleedOut_RunnerWeekly' => 5,
        '/Game/Challenges/Weekly/Challenge_Greed_RunnerWeekly.Challenge_Greed_RunnerWeekly' => 50,
        '/Game/Challenges/Weekly/Challenge_Shields_RunnerWeekly.Challenge_Shields_RunnerWeekly' => 20,
        '/Game/Challenges/Challenge_Deliver_Runner.Challenge_Deliver_Runner' => 150,
        '/Game/Challenges/Weekly/Challenge_SpeedCapture_RunnerWeekly.Challenge_SpeedCapture_RunnerWeekly' => 15,
        '/Game/Challenges/Weekly/Challenge_UPs_RunnerWeekly.Challenge_UPs_RunnerWeekly' => 5,
        '/Game/Challenges/Weekly/Challenge_Wasteful_RunnerWeekly.Challenge_Wasteful_RunnerWeekly' => 100,
        '/Game/Challenges/Challenge_JustPlay.Challenge_JustPlay' => 5,
        '/Game/Challenges/Progression/General/Challenge_Heal_Runner.Challenge_Heal_Runner' => 600,
        '/Game/Challenges/Progression/General/Challenge_Evade_Runner.Challenge_Evade_Runner' => 150,
    ];

    const AVAILABLE_WEEKLY_HUNTER = [
        '/Game/Challenges/Weekly/Challenge_ARB_Damage_HunterWeekly.Challenge_ARB_Damage_HunterWeekly' => 5000,
        '/Game/Challenges/Weekly/Challenge_AssaultRifleWins_HunterWeekly.Challenge_AssaultRifleWins_HunterWeekly' => 100,
        '/Game/Challenges/Weekly/Challenge_Damage_HunterWeekly.Challenge_Damage_HunterWeekly' => 5000,
        '/Game/Challenges/Weekly/Challenge_DroneActivation_HunterWeekly.Challenge_DroneActivation_HunterWeekly' => 25,
        '/Game/Challenges/Weekly/Challenge_Greed_HunterWeekly.Challenge_Greed_HunterWeekly' => 50,
        '/Game/Challenges/Weekly/Challenge_Headshot_HunterWeekly.Challenge_Headshot_HunterWeekly' => 10,
        '/Game/Challenges/Weekly/Challenge_HuntingShotgunWins_HunterWeekly.Challenge_HuntingShotgunWins_HunterWeekly' => 10,
        '/Game/Challenges/Weekly/Challenge_InDenial_HunterWeekly.Challenge_InDenial_HunterWeekly' => 20,
        '/Game/Challenges/Weekly/Challenge_LMGWins_HunterWeekly.Challenge_LMGWins_HunterWeekly' => 10,
        '/Game/Challenges/Weekly/Challenge_Reveals_hunterWeekly.Challenge_Reveals_hunterWeekly' => 10,
        '/Game/Challenges/Weekly/Challenge_RingOut_hunterWeekly.Challenge_RingOut_hunterWeekly' => 5,
        '/Game/Challenges/Weekly/Challenge_Mines_HunterWeekly.Challenge_Mines_HunterWeekly' => 10,
        '/Game/Challenges/Weekly/Challenge_ShotgunDowns_HunterWeekly.Challenge_ShotgunDowns_HunterWeekly' => 10,
        '/Game/Challenges/Weekly/Challenge_Wasteful_HunterWeekly.Challenge_Wasteful_HunterWeekly' => 100,
        '/Game/Challenges/Challenge_JustPlay.Challenge_JustPlay' => 5,
    ];

    // CurrencyA = Iron, CurrencyB = Blood Cells, CurrencyC = Ink Cells. One of the three is picked per challenge.
    // Scaled to the catalog prices: weapon/power levels cost 50-275 Ink Cells, perk levels 50-450 Blood Cells.
    // Iron is higher because it mostly pays for cosmetics (1100 and up).
    const DAILY_REWARDS = [
        'CurrencyA' => [
            'min' => 250,
            'max' => 500,
        ],
        'CurrencyB' => [
            'min' => 100,
            'max' => 250,
        ],
        'CurrencyC' => [
            'min' => 100,
            'max' => 250,
        ],
    ];

    const WEEKLY_REWARDS = [
        'CurrencyA' => [
            'min' => 750,
            'max' => 1250,
        ],
        'CurrencyB' => [
            'min' => 350,
            'max' => 550,
        ],
        'CurrencyC' => [
            'min' => 250,
            'max' => 500,
        ],
    ];

    /**
     * Makes a new TimedChallenge Instance that's not yet saved to the Database.
     *
     * @param Carbon $startTime
     * @param Faction $faction
     * @param ChallengeType $type
     * @param string[] $excludedBlueprints Blueprints that are already used by another challenge active at the same time.
     *                                     The client can show such a blueprint twice, so we avoid picking it again if possible.
     * @return TimedChallenge
     * @throws TimedChallengeFactoryException
     */
    public static function makeChallenge(
        Carbon $startTime,
        Faction $faction,
        ChallengeType $type,
        array $excludedBlueprints = [],
    ): TimedChallenge
    {
        [$blueprintPath, $completionValue] = static::pickChallenge($faction, $type, $excludedBlueprints);

        $challenge = new TimedChallenge();
        $challenge->type = $type;
        $challenge->faction = $faction;
        $challenge->blueprint_path = $blueprintPath;
        $challenge->completion_value = $completionValue;

        $challenge->start_time = $startTime;

        if($type === ChallengeType::Daily)
            $challenge->end_time = $startTime->copy()->addDay();
        else
            $challenge->end_time = $startTime->copy()->addWeek();

        $challenge->rewards = [static::pickReward($type)];

        return $challenge;
    }

    /**
     * @return array<string, array<string, int>> All challenge pools, keyed by a readable name.
     */
    public static function allPools(): array
    {
        return [
            'AVAILABLE_DAILY_RUNNER' => static::AVAILABLE_DAILY_RUNNER,
            'AVAILABLE_DAILY_HUNTER' => static::AVAILABLE_DAILY_HUNTER,
            'AVAILABLE_WEEKLY_RUNNER' => static::AVAILABLE_WEEKLY_RUNNER,
            'AVAILABLE_WEEKLY_HUNTER' => static::AVAILABLE_WEEKLY_HUNTER,
        ];
    }

    /**
     * The client loads the "challengeBlueprint" as an object path and silently drops the challenge
     * if it can't be loaded, so a malformed path means the challenge just disappears in-game.
     * Valid form: /Game/Some/Folder/AssetName.AssetName
     */
    public static function isValidBlueprintPath(string $path): bool
    {
        if (!preg_match('#^/Game(?:/[A-Za-z0-9_]+)+\.([A-Za-z0-9_]+)$#', $path, $matches))
            return false;

        $packageName = substr($path, strrpos($path, '/') + 1, strrpos($path, '.') - strrpos($path, '/') - 1);

        return $packageName === $matches[1];
    }

    protected static function pickChallenge(
        Faction $faction,
        ChallengeType $type,
        array $excludedBlueprints = [],
    ): array {
        $challengeArray = match ($faction) {
            Faction::Hunter => $type === ChallengeType::Daily ? static::AVAILABLE_DAILY_HUNTER : static::AVAILABLE_WEEKLY_HUNTER,
            Faction::Runner => $type === ChallengeType::Daily ?  static::AVAILABLE_DAILY_RUNNER : static::AVAILABLE_WEEKLY_RUNNER,
            default => null,
        };

        if($challengeArray === null)
            throw new TimedChallengeFactoryException('Unallowed Faction ('. $faction->value .'), could not select a challenge.');

        // Never hand out a path the client can't load, it would just vanish from the challenge list.
        $challengeArray = array_filter(
            $challengeArray,
            fn (string $path) => static::isValidBlueprintPath($path),
            ARRAY_FILTER_USE_KEY,
        );

        // Avoid the same blueprint being active twice at the same time (e.g. JustPlay as daily and weekly,
        // or for both factions). Only fall back to the full pool if everything would be excluded.
        $withoutExcluded = array_diff_key($challengeArray, array_flip($excludedBlueprints));
        if (!empty($withoutExcluded))
            $challengeArray = $withoutExcluded;

        if (empty($challengeArray))
            throw new TimedChallengeFactoryException('No valid challenge blueprint available for '. $faction->value .' '. $type->value .'.');

        $blueprintPath = array_rand($challengeArray);
        $completionValue = $challengeArray[$blueprintPath];

        return [$blueprintPath, $completionValue];
    }

    /**
     * @param ChallengeType $type
     * @return Reward
     * @throws TimedChallengeFactoryException
     */
    public static function pickReward(
        ChallengeType $type,
    ): Reward {
        $rewardsArray = match ($type) {
            ChallengeType::Daily => static::DAILY_REWARDS,
            ChallengeType::Weekly => static::WEEKLY_REWARDS,
            default => null,
        };

        if($rewardsArray === null)
            throw new TimedChallengeFactoryException('Unallowed Challenge Type (' . $type->value . '), could not select a reward.');

        $pickedReward = array_rand($rewardsArray);

        return new Reward(
            RewardType::Currency,
            round(rand($rewardsArray[$pickedReward]['min'], $rewardsArray[$pickedReward]['max']) / 10) * 10,
            $pickedReward,
        );
    }
}
