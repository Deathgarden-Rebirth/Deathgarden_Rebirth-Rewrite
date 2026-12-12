<?php

namespace App\Classes\Analytics;

/**
 * Turns the analytics payloads the game sends into database rows.
 * Has no framework dependencies so the parsing can be tested on its own.
 */
class MatchAnalyticsParser
{
    /** Fields every gm_* event has; they become columns, everything else goes into the data column. */
    private const COMMON_EVENT_FIELDS = [
        'event_id', 'event_type', 'event_time', 'event_order', 'session_id', 'session_match_id',
        'player_id', 'player_session_id', 'player_pos_x', 'player_pos_y', 'player_pos_z',
    ];

    public const LOADOUT_EVENT = 'gm_player_loadout_completed';

    /**
     * Rows for analytics_matches and analytics_match_players from the data object of an EndOfMatchMetric.
     *
     * @return array{match: array<string, mixed>, players: array<int, array<string, mixed>>}|null
     */
    public static function parseEndOfMatch(array $data): ?array
    {
        $matchId = $data['matchId'] ?? null;
        if (! is_string($matchId) || ! self::isUuid($matchId)) {
            return null;
        }

        $round = $data['roundEvents'][0] ?? [];
        $exit = $round['endOfRoundExitState'] ?? [];
        $objectives = $round['endOfRoundObjectiveState'] ?? [];

        $match = [
            'id' => strtolower($matchId),
            'game_version' => self::str($data['gameVersion'] ?? null, 64),
            'biome' => self::str($round['biomeName'] ?? null, 128),
            'weather' => self::str($round['weather'] ?? null, 128),
            'random_seed' => self::intOrNull($round['randomSeed'] ?? null),
            'round_length' => self::intOrNull($round['roundLength'] ?? null),
            'runner_count' => self::intOrNull($round['runnerCount'] ?? null),
            'hunter_count' => self::intOrNull($round['hunterCount'] ?? null),
            'exit_opened' => isset($exit['bAreExitOpened']) ? (bool) $exit['bAreExitOpened'] : null,
            'exit_open_reason' => self::str($exit['openReason'] ?? null, 64),
            'objectives_completed' => isset($objectives['bAreObjectivesCompleted']) ? (bool) $objectives['bAreObjectivesCompleted'] : null,
            'captured_objectives' => self::intOrNull($objectives['fullyCapturedObjectivesCount'] ?? null),
            'hit_detection_error_rate' => isset($data['hitDetectionErrorRate']) && is_numeric($data['hitDetectionErrorRate'])
                ? (float) $data['hitDetectionErrorRate'] : null,
        ];

        $players = [];
        foreach (['Runner' => $data['runnerMatchAnalytics'] ?? [], 'Hunter' => $data['hunterMatchAnalytics'] ?? []] as $faction => $entries) {
            if (! is_array($entries)) {
                continue;
            }
            foreach ($entries as $entry) {
                $player = self::parsePlayer($faction, $entry);
                if ($player !== null) {
                    $players[] = $player;
                }
            }
        }

        return ['match' => $match, 'players' => $players];
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function parsePlayer(string $faction, mixed $entry): ?array
    {
        if (! is_array($entry)) {
            return null;
        }
        $round = $entry['roundEvents'][0] ?? null;
        if (! is_array($round)) {
            return null;
        }

        // playerUniqueId is the backend user id
        $userId = $entry['playerUniqueId'] ?? null;
        $userId = is_string($userId) && self::isUuid($userId) ? strtolower($userId) : null;
        $combined = $round['combinedRangedWeapons'] ?? [];
        $isHunter = $faction === 'Hunter';

        return [
            'user_id' => $userId,
            'faction' => $faction,
            'role' => self::str($round['role'] ?? null, 64),
            'state' => self::str($round['state'] ?? null, 32),
            'downs' => self::count($isHunter ? ($round['downCount'] ?? 0) : ($round['downedCount'] ?? 0)),
            'executions' => self::count($round['executionCount'] ?? 0),
            'revives' => self::count($round['rescueCount'] ?? 0),
            'damage_to_hunter' => self::count($round['damageDealtToHunter'] ?? 0),
            'damage_taken' => self::count($round['damageTaken'] ?? 0),
            'blood_banked' => self::count($round['bankedBloodCount'] ?? 0),
            'chases' => self::count($round['chaseAmount'] ?? 0),
            'chases_escaped' => self::count($round['chaseAmountEscape'] ?? 0),
            'shots_fired' => self::count($combined['totalShotsFired'] ?? 0),
            'character_hits' => self::count($combined['charactersHitCount'] ?? 0),
            'headshots' => self::count($combined['headshotCount'] ?? 0),
            'ping_average' => self::pingAverage($round['pingInformation'] ?? null),
            'weapons' => self::weapons($round['rangedWeapons'] ?? []),
            'perks' => array_values(array_filter(
                is_array($round['perksChosen'] ?? null) ? $round['perksChosen'] : [],
                fn ($perk) => is_string($perk) && $perk !== '' && $perk !== 'Empty' && $perk !== 'invalid',
            )),
            'raw' => $round,
        ];
    }

    /**
     * Sums the per-weapon stats by weapon class. The game splits one weapon over instance keys
     * (BP_Bow_C_2 holds the shots, BP_Bow_C the hits), so the instance suffix is removed first.
     *
     * @return array<int, array{weapon: string, shots: int, hits: int, characterHits: int, headshots: int}>
     */
    public static function weapons(mixed $rangedWeapons): array
    {
        if (! is_array($rangedWeapons)) {
            return [];
        }
        $sums = [];
        foreach ($rangedWeapons as $weapon) {
            $key = $weapon['key'] ?? null;
            $entry = $weapon['entry'] ?? null;
            if (! is_string($key) || ! is_array($entry)) {
                continue;
            }
            $name = self::weaponClass($key);
            $sums[$name] ??= ['weapon' => $name, 'shots' => 0, 'hits' => 0, 'characterHits' => 0, 'headshots' => 0];
            $sums[$name]['shots'] += self::count($entry['totalShotsFired'] ?? 0);
            $sums[$name]['hits'] += self::count($entry['totalHitCount'] ?? 0);
            $sums[$name]['characterHits'] += self::count($entry['charactersHitCount'] ?? 0);
            $sums[$name]['headshots'] += self::count($entry['headshotCount'] ?? 0);
        }

        return array_values($sums);
    }

    /**
     * Vambrace power bolts of a Scavenger, from the raw round data of an EndOfMatchMetric.
     * The bow's shot count holds arrows and vambrace bolts together (totalShotsFired = Resource.Ammo.ClipExpended
     * + Resource.NPIExpended in the live logs), so the bolts come from the NPI resource. A bolt that takes effect
     * is counted in effectsAppliedCounts under its effect class (BP_Arrow_Heal_C, BP_Caltrop_Stun_T1_C ...),
     * once per character it affects. Scavengers only apply effects through their vambrace power, so all of
     * them are counted.
     *
     * @return array{bolts: int, effects: int}
     */
    public static function vambraceBolts(mixed $resourcesUsage, mixed $effectsApplied): array
    {
        $bolts = 0;
        foreach (is_array($resourcesUsage) ? $resourcesUsage : [] as $resource) {
            if (($resource['type'] ?? null) === 'Resource.NPIExpended') {
                $bolts += self::count($resource['amount'] ?? 0);
            }
        }
        $effects = 0;
        foreach (is_array($effectsApplied) ? $effectsApplied : [] as $effect) {
            if (is_string($effect['effectSource'] ?? null)) {
                $effects += self::count($effect['count'] ?? 0);
            }
        }

        return ['bolts' => $bolts, 'effects' => $effects];
    }

    /** BP_AssaultRifle_C_0 -> BP_AssaultRifle_C */
    public static function weaponClass(string $key): string
    {
        return preg_replace('/_\d+$/', '', $key);
    }

    /**
     * Row for analytics_events from one gm_* event of a gameDataAnalytics/batch request.
     * Returns null for the old-format events (HealEvent, XpEvent ...), they duplicate the gm_* ones.
     *
     * @return array<string, mixed>|null
     */
    public static function parseEvent(mixed $event): ?array
    {
        if (! is_array($event)) {
            return null;
        }
        $type = $event['eventType'] ?? null;
        $data = $event['data'] ?? null;
        if (! is_string($type) || ! str_starts_with($type, 'gm_') || ! is_array($data)) {
            return null;
        }
        $eventId = $data['event_id'] ?? null;
        $matchId = $data['session_match_id'] ?? null;
        if (! is_string($eventId) || ! self::isUuid($eventId) || ! is_string($matchId) || ! self::isUuid($matchId)) {
            return null;
        }

        $extra = array_diff_key($data, array_flip(self::COMMON_EVENT_FIELDS));
        $playerId = $data['player_id'] ?? null;

        return [
            'event_id' => strtolower($eventId),
            'analytics_match_id' => strtolower($matchId),
            'event_type' => self::str($type, 64),
            'event_order' => self::intOrNull($data['event_order'] ?? null),
            'event_time' => self::eventTime($data['event_time'] ?? null),
            'player_id' => is_string($playerId) && self::isUuid($playerId) ? strtolower($playerId) : null,
            'pos_x' => self::floatOrNull($data['player_pos_x'] ?? null),
            'pos_y' => self::floatOrNull($data['player_pos_y'] ?? null),
            'pos_z' => self::floatOrNull($data['player_pos_z'] ?? null),
            'data' => $extra,
        ];
    }

    /**
     * Row for analytics_loadouts from the data of a gm_player_loadout_completed event.
     *
     * @return array<string, mixed>|null
     */
    public static function parseLoadout(array $data): ?array
    {
        $matchId = $data['session_match_id'] ?? null;
        $playerId = $data['player_id'] ?? null;
        $character = $data['character_name'] ?? null;
        if (! is_string($matchId) || ! self::isUuid($matchId) || ! is_string($playerId) || ! self::isUuid($playerId) || ! is_string($character)) {
            return null;
        }

        // "Hunter.Inquisitor" / "Runner.Smoke"
        [$faction, $name] = str_contains($character, '.') ? explode('.', $character, 2) : ['', $character];

        $collect = function (string $prefix) use ($data): array {
            $values = [];
            foreach ($data as $key => $value) {
                if (str_starts_with($key, $prefix) && is_string($value) && $value !== '' && $value !== 'Empty' && $value !== 'invalid') {
                    $values[] = $value;
                }
            }

            return $values;
        };
        $cosmetics = [];
        foreach ($data as $key => $value) {
            if (str_starts_with($key, 'item_') && is_string($value) && $value !== '') {
                $cosmetics[substr($key, 5)] = $value;
            }
        }

        return [
            'analytics_match_id' => strtolower($matchId),
            'user_id' => strtolower($playerId),
            'faction' => $faction === 'Hunter' ? 'Hunter' : 'Runner',
            'character' => self::str($name, 64),
            'gender' => self::str($data['gender_name'] ?? null, 16),
            'powers' => $collect('power_'),
            'perks' => $collect('perk_'),
            'cosmetics' => $cosmetics,
        ];
    }

    public static function isUuid(string $value): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1;
    }

    private static function pingAverage(mixed $ping): ?int
    {
        if (! is_array($ping) || ($ping['readCount'] ?? 0) <= 0 || ! is_numeric($ping['average'] ?? null)) {
            return null;
        }
        // The host itself reports an average of 0
        $average = (int) $ping['average'];

        return $average > 0 ? $average : null;
    }

    private static function eventTime(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $time = date_create_immutable($value);
        if ($time === false) {
            return null;
        }

        return $time->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.v');
    }

    private static function count(mixed $value): int
    {
        return is_numeric($value) && $value > 0 ? (int) $value : 0;
    }

    private static function intOrNull(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private static function floatOrNull(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    private static function str(mixed $value, int $max): ?string
    {
        if (! is_string($value) || $value === '' || $value === 'None') {
            return null;
        }

        return mb_substr($value, 0, $max);
    }
}
