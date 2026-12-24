<?php

namespace App\Classes\Config;

use App\Enums\Game\Faction;

/**
 * The challenges the game has, for the challenge list of an event. The game loads them by path and leaves out a
 * challenge it cannot load, so the admin area offers this list instead of a free text field.
 *
 * Each entry: blueprint path => [faction (null: Hunter or Scavenger, decided per event), the game's own text,
 * usual goal (null: not used by the daily, weekly or event challenges so far)].
 */
abstract class EventChallengeConfig
{
    const CHALLENGES = [
        // General
        '/Game/Challenges/Challenge_Deliver_Runner.Challenge_Deliver_Runner' => [
            Faction::Runner, 'Deliver {0} Blood', 15,
        ],
        '/Game/Challenges/Challenge_Down_Hunter.Challenge_Down_Hunter' => [
            Faction::Hunter, 'Down {0} Scavengers', 3,
        ],
        '/Game/Challenges/Challenge_DroneCharger_Hunter.Challenge_DroneCharger_Hunter' => [
            Faction::Hunter, 'Activate {0} Drones', null,
        ],
        '/Game/Challenges/Challenge_JustPlay.Challenge_JustPlay' => [
            null, 'Complete {0} matches', 1,
        ],
        '/Game/Challenges/Daily/Challenge_Domination_Hunter.Challenge_Domination_Hunter' => [
            Faction::Hunter, 'Dominate {0} Game(s)', null,
        ],
        '/Game/Challenges/Daily/Challenge_Domination_Runner.Challenge_Domination_Runner' => [
            Faction::Runner, 'Dominate {0} Game(s)', null,
        ],
        '/Game/Challenges/Events/Challenge_Darkness_Hunter.Challenge_Darkness_Hunter' => [
            Faction::Hunter, 'Add to the Harvest by Downing {0} Scavengers.', null,
        ],
        '/Game/Challenges/Events/Challenge_Darkness_Runner.Challenge_Darkness_Runner' => [
            Faction::Runner, 'Fight against the darkness by reviving {0} Scavengers', null,
        ],

        // Character progression (not used as timed challenges before)
        '/Game/Challenges/Progression/General/Challenge_Aim_Hunter.Challenge_Aim_Hunter' => [
            Faction::Hunter, 'Down {0} Scavengers while Aiming Down Sights', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_AssistAChase_Runner.Challenge_AssistAChase_Runner' => [
            Faction::Runner, 'Assist fellow Scavengers by using your Vambrace Power on them during {0} chases', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_BloodMode_Runner.Challenge_BloodMode_Runner' => [
            Faction::Runner, 'Survive until Blood Mode {0} times', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_Climb_Runner.Challenge_Climb_Runner' => [
            Faction::Runner, 'Climb {0} meters', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_CollectAmmo.Challenge_CollectAmmo' => [
            null, 'Collect {0} Ammo Crates', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_CollectHealthCrates.Challenge_CollectHealthCrates' => [
            null, 'Collect {0} Health Crates', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_CollectWeaponUpgrades_Runner.Challenge_CollectWeaponUpgrades_Runner' => [
            Faction::Runner, 'Collect {0} Power Core Crates', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_ConstructDefeats_Runner.Challenge_ConstructDefeats_Runner' => [
            Faction::Runner, 'Earn {0} XP from the \'Construct Defeats\' Tally screen category', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_Crouch_Runner.Challenge_Crouch_Runner' => [
            Faction::Runner, 'Crouch {0} seconds', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_Damage_Hunter.Challenge_Damage_Hunter' => [
            Faction::Hunter, 'Deal {0} damage from all sources', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_DangerClose_Runner.Challenge_DangerClose_Runner' => [
            Faction::Runner, 'Be \'Danger Close\' to the Hunter {0} times', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_DestroyConstructs_Runner.Challenge_DestroyConstructs_Runner' => [
            Faction::Runner, 'Destroy {0} Hunter Constructs (Anti Personnel Turret, Proximity Mines and Activated Drones)', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_DisableDrones_Runner.Challenge_DisableDrones_Runner' => [
            Faction::Runner, 'Disable {0} Drones', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_Downing_Hunter.Challenge_Downing_Hunter' => [
            Faction::Hunter, 'Earn {0} XP from the \'Downing\' Tally screen category', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_Drones_Hunter.Challenge_Drones_Hunter' => [
            Faction::Hunter, 'Earn {0} XP from the \'Drones\' Tally screen category', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_Evade_Runner.Challenge_Evade_Runner' => [
            Faction::Runner, 'Evade {0} times', 25,
        ],
        '/Game/Challenges/Progression/General/Challenge_Execution_Hunter.Challenge_Execution_Hunter' => [
            Faction::Hunter, 'Earn {0} XP from the \'Execution/Recycle\' Tally screen category', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_Exit_Runner.Challenge_Exit_Runner' => [
            Faction::Runner, 'Escape the Deathgarden {0} times', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_Fall_Runner.Challenge_Fall_Runner' => [
            Faction::Runner, 'Fall {0} meters', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_HackCrates_Hunter.Challenge_HackCrates_Hunter' => [
            Faction::Hunter, 'Hack {0} objects', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_Hacking_Hunter.Challenge_Hacking_Hunter' => [
            Faction::Hunter, 'Earn {0} XP from the \'Hacking\' Tally screen category', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_Hang_Runner.Challenge_Hang_Runner' => [
            Faction::Runner, 'Wall Cling for {0} seconds', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_Heal_Runner.Challenge_Heal_Runner' => [
            Faction::Runner, 'Heal {0} damage', 100,
        ],
        '/Game/Challenges/Progression/General/Challenge_HunterClose_Runner.Challenge_HunterClose_Runner' => [
            Faction::Runner, 'Earn {0} XP from the \'Hunter Close\' XP Tally screen category', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_Jump_Runner.Challenge_Jump_Runner' => [
            Faction::Runner, 'Jump {0} times', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_LastMAnStanding_Hunter.Challenge_LastMAnStanding_Hunter' => [
            Faction::Hunter, 'Trigger Last Scavengers Standing mode (4 Executions) {0} times', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_MarkAmmo_Runner.Challenge_MarkAmmo_Runner' => [
            Faction::Runner, 'Mark {0} Ammo Crates', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_MarkBloodPile_Runner.Challenge_MarkBloodPile_Runner' => [
            Faction::Runner, 'Mark {0} Blood Piles', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_MarkCapturePoint_Runner.Challenge_MarkCapturePoint_Runner' => [
            Faction::Runner, 'Mark {0} Blood Spire', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_MarkHealth_Runner.Challenge_MarkHealth_Runner' => [
            Faction::Runner, 'Mark {0} Health Crates', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_MarkNPI_Runner.Challenge_MarkNPI_Runner' => [
            Faction::Runner, 'Mark {0} Power Core Crates', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_Mark_Runner.Challenge_Mark_Runner' => [
            Faction::Runner, 'Mark {0} objects', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_Powers_Hunter.Challenge_Powers_Hunter' => [
            Faction::Hunter, 'Use any Power {0} times', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_Ressources_Runner.Challenge_Ressources_Runner' => [
            Faction::Runner, 'Earn {0} XP from the \'Resources\' Tally screen category', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_Reveal_Hunter.Challenge_Reveal_Hunter' => [
            Faction::Hunter, 'Reveal {0} Scavengers', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_Revive_Runner.Challenge_Revive_Runner' => [
            Faction::Runner, 'Revive {0} Scavengers', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_RingOut_Hunter.Challenge_RingOut_Hunter' => [
            Faction::Hunter, 'Knock {0} Scavengers out of the arena', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_SpendNPI_Runner.Challenge_SpendNPI_Runner' => [
            Faction::Runner, 'Spend {0} Power Cores', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_Stomp_Hunter.Challenge_Stomp_Hunter' => [
            Faction::Hunter, 'Damage {0} Scavengers with Shock (melee)', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_Supercharge_Hunter.Challenge_Supercharge_Hunter' => [
            Faction::Hunter, 'Supercharge {0} seconds', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_SurviveAChase_Runner.Challenge_SurviveAChase_Runner' => [
            Faction::Runner, 'Survive {0} Chases', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_TakeDamage_Runner.Challenge_TakeDamage_Runner' => [
            Faction::Runner, 'Take a total of {0} damage and survive', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_TeamActions_Runner.Challenge_TeamActions_Runner' => [
            Faction::Runner, 'Earn {0} XP from the \'Team Actions\' Tally screen category', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_Travel_Hunter.Challenge_Travel_Hunter' => [
            Faction::Hunter, 'Travel {0} meters', null,
        ],
        '/Game/Challenges/Progression/General/Challenge_Travel_Runner.Challenge_Travel_Runner' => [
            Faction::Runner, 'Travel {0} meters', null,
        ],

        // Weekly
        '/Game/Challenges/Weekly/Challenge_ARB_Damage_HunterWeekly.Challenge_ARB_Damage_HunterWeekly' => [
            Faction::Hunter, 'Deal {0} damage with the Burst Rifle', 5000,
        ],
        '/Game/Challenges/Weekly/Challenge_AssaultRifleWins_HunterWeekly.Challenge_AssaultRifleWins_HunterWeekly' => [
            Faction::Hunter, 'Down {0} Scavengers with any Assault Rifle (includes the Snake Bite, Trisynkt .45C, LMG & Cerberus 3BC)', 100,
        ],
        '/Game/Challenges/Weekly/Challenge_BleedOut_HunterWeekly.Challenge_BleedOut_HunterWeekly' => [
            Faction::Hunter, 'Execute {0} Scavengers by Bleed Out', null,
        ],
        '/Game/Challenges/Weekly/Challenge_BleedOut_RunnerWeekly.Challenge_BleedOut_RunnerWeekly' => [
            Faction::Runner, 'Revive {0} fellow Scavengers', 1,
        ],
        '/Game/Challenges/Weekly/Challenge_Damage_HunterWeekly.Challenge_Damage_HunterWeekly' => [
            Faction::Hunter, 'Deal {0} Damage', 5000,
        ],
        '/Game/Challenges/Weekly/Challenge_Double_HunterWeekly.Challenge_Double_HunterWeekly' => [
            Faction::Hunter, 'Get {0} double kills with the MowZer 320 Auto Sniper Rifle (down 2 Scavengers in a short period of time)', null,
        ],
        '/Game/Challenges/Weekly/Challenge_DroneActivation_HunterWeekly.Challenge_DroneActivation_HunterWeekly' => [
            Faction::Hunter, 'Activate {0} Drones', 5,
        ],
        '/Game/Challenges/Weekly/Challenge_Efficient_HunterWeekly.Challenge_Efficient_HunterWeekly' => [
            Faction::Hunter, 'Down {0} Scavengers while maintaining an accuracy ratio better than 2:1', null,
        ],
        '/Game/Challenges/Weekly/Challenge_Emotional_HunterWeekly.Challenge_Emotional_HunterWeekly' => [
            Faction::Hunter, 'Perform an Emote within 5 seconds of downing Scavenger {0} times', null,
        ],
        '/Game/Challenges/Weekly/Challenge_Emotional_RunnerWeekly.Challenge_Emotional_RunnerWeekly' => [
            Faction::Runner, 'Perform an emote within 5 seconds after a blood delivery {0} times', null,
        ],
        '/Game/Challenges/Weekly/Challenge_Greed_HunterWeekly.Challenge_Greed_HunterWeekly' => [
            Faction::Hunter, 'Pick up {0} Ammo Crates', 50,
        ],
        '/Game/Challenges/Weekly/Challenge_Greed_RunnerWeekly.Challenge_Greed_RunnerWeekly' => [
            Faction::Runner, 'Pick up {0} Ammo Crates', 50,
        ],
        '/Game/Challenges/Weekly/Challenge_Headshot_HunterWeekly.Challenge_Headshot_HunterWeekly' => [
            Faction::Hunter, 'Get {0} headshots with a Sniper Rifle', 10,
        ],
        '/Game/Challenges/Weekly/Challenge_HuntingShotgunWins_HunterWeekly.Challenge_HuntingShotgunWins_HunterWeekly' => [
            Faction::Hunter, 'Down {0} Scavengers with the Flynn Sn14 Hunting Shotgun', 10,
        ],
        '/Game/Challenges/Weekly/Challenge_InDenial_HunterWeekly.Challenge_InDenial_HunterWeekly' => [
            Faction::Hunter, 'Deny {0} Health Crates', 3,
        ],
        '/Game/Challenges/Weekly/Challenge_LMGWins_HunterWeekly.Challenge_LMGWins_HunterWeekly' => [
            Faction::Hunter, 'Down {0} Scavengers with the PassaM HackSaw T24 LMG', 10,
        ],
        '/Game/Challenges/Weekly/Challenge_Mines_HunterWeekly.Challenge_Mines_HunterWeekly' => [
            Faction::Hunter, 'Down {0} Scavengers with Mines', 10,
        ],
        '/Game/Challenges/Weekly/Challenge_Mines_RunnerWeekly.Challenge_Mines_RunnerWeekly' => [
            Faction::Runner, 'Destroy {0} Mines', null,
        ],
        '/Game/Challenges/Weekly/Challenge_Reveals_hunterWeekly.Challenge_Reveals_hunterWeekly' => [
            Faction::Hunter, 'Down {0} Revealed Scavengers', 10,
        ],
        '/Game/Challenges/Weekly/Challenge_RingOut_hunterWeekly.Challenge_RingOut_hunterWeekly' => [
            Faction::Hunter, 'Knock {0} Scavengers out of the Deathgarden any way you can', 5,
        ],
        '/Game/Challenges/Weekly/Challenge_Shields_RunnerWeekly.Challenge_Shields_RunnerWeekly' => [
            Faction::Runner, 'Shield fellow Scavengers {0} times', 5,
        ],
        '/Game/Challenges/Weekly/Challenge_ShotgunDowns_HunterWeekly.Challenge_ShotgunDowns_HunterWeekly' => [
            Faction::Hunter, 'Down {0} Scavengers with any Shotgun (includes Jasper 67V, Mauler 190 and Flynn Sn14)', 10,
        ],
        '/Game/Challenges/Weekly/Challenge_SpeedCapture_RunnerWeekly.Challenge_SpeedCapture_RunnerWeekly' => [
            Faction::Runner, 'Deliver {0} Blood in the (1st) minute of the match', 15,
        ],
        '/Game/Challenges/Weekly/Challenge_Speed_HunterWeekly.Challenge_Speed_HunterWeekly' => [
            Faction::Hunter, 'Down {0} Scavengers with the Jasper 67V Auto Shotgun in the (1st) minute of the match', null,
        ],
        '/Game/Challenges/Weekly/Challenge_Stuns_RunnerWeekly.Challenge_Stuns_RunnerWeekly' => [
            Faction::Runner, 'Stun the Hunter {0} times', null,
        ],
        '/Game/Challenges/Weekly/Challenge_Turrets_HunterWeekly.Challenge_Turrets_HunterWeekly' => [
            Faction::Hunter, 'Down {0} Scavengers with Turrets or Mines', null,
        ],
        '/Game/Challenges/Weekly/Challenge_Turrets_RunnerWeekly.Challenge_Turrets_RunnerWeekly' => [
            Faction::Runner, 'Destroy {0} Turrets or Mines', null,
        ],
        '/Game/Challenges/Weekly/Challenge_UPs_RunnerWeekly.Challenge_UPs_RunnerWeekly' => [
            Faction::Runner, 'Revive {0} fellow Scavengers', 5,
        ],
        '/Game/Challenges/Weekly/Challenge_Wasteful_HunterWeekly.Challenge_Wasteful_HunterWeekly' => [
            Faction::Hunter, 'Expend {0} rounds of ammo', 100,
        ],
        '/Game/Challenges/Weekly/Challenge_Wasteful_RunnerWeekly.Challenge_Wasteful_RunnerWeekly' => [
            Faction::Runner, 'Expend {0} Power Cores', 100,
        ],

        // One character
        '/Game/Challenges/Character/Challenge_Sawbones_Heal_Runner.Challenge_Sawbones_Heal_Runner' => [
            Faction::Runner, 'Heal {0} Health on fellow Scavengers as Sawbones', 500,
        ],
        '/Game/Challenges/Character/Challenge_Inked_Shield_Runner.Challenge_Inked_Shield_Runner' => [
            Faction::Runner, 'Shield {0} fellow Scavengers as Inked', 50,
        ],
        '/Game/Challenges/Character/Challenge_Fog_SmokeAssist_Runner.Challenge_Fog_SmokeAssist_Runner' => [
            Faction::Runner, 'Assist fellow Scavengers with your Smoke Screen during {0} chases as Fog', 20,
        ],
        '/Game/Challenges/Character/Challenge_Switch_Clone_Runner.Challenge_Switch_Clone_Runner' => [
            Faction::Runner, 'Clone {0} fellow Scavengers as Switch', 50,
        ],
        '/Game/Challenges/Character/Challenge_Ghost_ActiveCamo_Runner.Challenge_Ghost_ActiveCamo_Runner' => [
            Faction::Runner, 'Hit {0} fellow Scavengers with Active Camo as Ghost', 50,
        ],
        '/Game/Challenges/Character/Challenge_Dash_SpeedBoost_Runner.Challenge_Dash_SpeedBoost_Runner' => [
            Faction::Runner, 'Give {0} fellow Scavengers a Speed Boost as Dash', 20,
        ],
    ];

    public static function exists(string $path): bool
    {
        return isset(static::CHALLENGES[$path]);
    }

    /**
     * Factions the challenge can be given to.
     *
     * @return Faction[]
     */
    public static function factions(string $path): array
    {
        $faction = static::CHALLENGES[$path][0] ?? null;

        return $faction === null ? [Faction::Runner, Faction::Hunter] : [$faction];
    }

    /**
     * The text players read, with the goal filled in.
     */
    public static function text(string $path, int $goal): string
    {
        return str_replace('{0}', number_format($goal), static::CHALLENGES[$path][1] ?? $path);
    }

    /**
     * @return array<int, array{path: string, text: string, factions: string[], goal: int, proven: bool}>
     */
    public static function forEditor(): array
    {
        return collect(static::CHALLENGES)
            ->map(fn (array $challenge, string $path) => [
                'path' => $path,
                'text' => $challenge[1],
                'factions' => array_map(fn (Faction $faction) => $faction->value, static::factions($path)),
                'goal' => $challenge[2] ?? 10,
                'proven' => $challenge[2] !== null,
            ])
            ->values()
            ->all();
    }
}
