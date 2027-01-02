<?php

namespace App\Classes\Analytics;

use App\Enums\Game\CharacterState;
use App\Enums\Game\Faction;
use App\Enums\Game\Hunter;
use App\Enums\Game\Runner;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The numbers behind the Match Analytics admin tool.
 *
 * Wins and escapes come from the archived games (filled since 2024 by the end of match calls), so the
 * character charts have history from before the analytics tables existed. Perks, powers, weapons and
 * maps come from the analytics tables.
 */
class MatchAnalyticsQueries
{
    /** Perks and powers every player of the faction has: their pick rate says nothing, so the charts leave them out. */
    private const ALWAYS_EQUIPPED = [
        'Hunter' => ['perks' => ['deny deny deny'], 'powers' => ['supercharge']],
        'Runner' => ['perks' => [], 'powers' => []],
    ];

    /**
     * The maps of the Rebirth map pool (the biome definitions the Rebirth pak ships), so maps nobody played show too.
     * A played biome that is not listed here is added to the chart on its own.
     */
    public const MAP_POOL = [
        'Biome_Definition_ARC_BlastFurnace', 'Biome_Definition_ARC_Expedition', 'Biome_Definition_ARC_Fortress',
        'Biome_Definition_ARC_ScrapYard', 'Biome_Definition_DES_City', 'Biome_Definition_DES_Fortress',
        'Biome_Definition_DES_GoldRush', 'Biome_Definition_DES_Mayan', 'Biome_Definition_DES_OilField',
        'Biome_Definition_JUN_Fortress', 'Biome_Definition_RuinedCity', 'Biome_Definition_SLU_DownTown',
        'Biome_Definition_WA_Cemetery', 'Biome_Definition_WA_OG', 'Biome_Definition_WA_Rivers',
    ];

    /** Longest match minute the timeline shows. */
    private const TIMELINE_MINUTES = 20;

    private const CACHE_SECONDS = 300;

    /** Names the players know, for the internal character values. */
    public const CHARACTER_NAMES = [
        'Stalker' => 'Stalker',
        'Poacher' => 'Poacher',
        'Inquisitor' => 'Inquisitor',
        'Mass' => 'Veteran',
        'BountyHunter' => 'Bounty Hunter',
        'Smoke' => 'Fog',
        'Ink' => 'Inked',
        'Ghost' => 'Ghost',
        'Sawbones' => 'Sawbones',
        'Switch' => 'Switch',
        'Dash' => 'Dash',
        'Runner' => 'Deadfall',
        'Skandi' => 'Skandi',
    ];

    public static function characterName(string $character): string
    {
        return static::CHARACTER_NAMES[$character] ?? $character;
    }

    /**
     * Everything the page shows, cached for a few minutes per period.
     */
    public static function summary(MatchAnalyticsFilter $filter): array
    {
        return Cache::remember('match-analytics-summary:'.$filter->cacheKey(), static::CACHE_SECONDS, function () use ($filter) {

            return [
                'kpis' => static::kpis($filter),
                'matchesPerDay' => static::matchesPerDay($filter),
                'hunters' => static::hunterWinRates($filter),
                'runners' => static::runnerEscapeRates($filter),
                'hunterPerks' => static::loadoutStats($filter, Faction::Hunter, 'perks'),
                'runnerPerks' => static::loadoutStats($filter, Faction::Runner, 'perks'),
                'hunterPowers' => static::loadoutStats($filter, Faction::Hunter, 'powers'),
                'runnerPowers' => static::loadoutStats($filter, Faction::Runner, 'powers'),
                'weapons' => static::weaponAccuracy($filter),
                'vambrace' => static::vambraceAccuracy($filter),
                'blood' => static::bloodPerCharacter($filter),
                'disconnects' => static::disconnectsPerDay($filter),
                'durations' => static::durationsByMatchSize($filter),
                'gains' => static::gainsPerMatch($filter),
                'timeline' => static::matchTimeline($filter),
                'maps' => static::maps($filter),
                'gameModes' => static::gameModes($filter),
                'exitReasons' => static::exitReasons($filter),
                'generatedAt' => Carbon::now()->toDateTimeString(),
            ];
        });
    }

    /**
     * Choices of the character, map and game mode filters.
     *
     * @return array{characters: array<string, array<string, string>>, maps: array<string, string>, modes: string[]}
     */
    public static function filterOptions(): array
    {
        return Cache::remember('match-analytics-filter-options', static::CACHE_SECONDS, function () {
            $maps = array_unique([
                ...static::MAP_POOL,
                ...DB::table('analytics_matches')->whereNotNull('biome')->distinct()->pluck('biome')->all(),
            ]);
            $mapOptions = [];
            foreach ($maps as $map) {
                $mapOptions[$map] = static::biomeName($map);
            }
            asort($mapOptions);

            $modes = array_values(array_unique([
                ...DB::table('match_configurations')->orderBy('name')->pluck('name')->all(),
                ...DB::table('archived_games')->whereNotNull('match_configuration')->distinct()->pluck('match_configuration')->all(),
            ]));
            sort($modes);

            return [
                'characters' => [
                    'Hunters' => static::characterOptions(Faction::Hunter),
                    'Scavengers' => static::characterOptions(Faction::Runner),
                ],
                'maps' => $mapOptions,
                'modes' => $modes,
            ];
        });
    }

    /** @return array<string, string> internal value => name */
    private static function characterOptions(Faction $faction): array
    {
        $options = [];
        foreach (static::characterValues($faction) as $value) {
            $options[$value] = static::characterName($value);
        }
        asort($options);

        return $options;
    }

    private static function kpis(MatchAnalyticsFilter $filter): array
    {
        $games = $filter->apply(DB::table('archived_games'), 'created_at', 'id');
        $matches = (clone $games)->count();
        $hunterWins = (clone $games)->where('dominant_faction', Faction::Hunter->value)->count();

        $runners = static::progressions($filter)->whereIn('played_character', static::characterValues(Faction::Runner));
        $runnerCount = (clone $runners)->count();
        $escapes = (clone $runners)->where('character_state', CharacterState::Escaped->value)->count();

        $analytics = $filter->apply(DB::table('analytics_matches'), 'created_at', 'id');

        return [
            'matches' => $matches,
            'analyticsMatches' => (clone $analytics)->count(),
            'hunterWinRate' => static::rate($hunterWins, $matches),
            'escapeRate' => static::rate($escapes, $runnerCount),
            'averageLength' => (int) round((float) (clone $analytics)->avg('round_length')),
        ];
    }

    private static function matchesPerDay(MatchAnalyticsFilter $filter): array
    {
        $rows = $filter->apply(DB::table('archived_games'), 'created_at', 'id')
            ->selectRaw('DATE(created_at) as day, COUNT(*) as matches, SUM(dominant_faction = ?) as hunter_wins', [Faction::Hunter->value])
            ->groupBy('day')
            ->orderBy('day')
            ->get();

        return [
            'labels' => $rows->pluck('day')->all(),
            'matches' => $rows->pluck('matches')->map(fn ($v) => (int) $v)->all(),
            'hunterWinRate' => $rows->map(fn ($r) => static::rate((int) $r->hunter_wins, (int) $r->matches))->all(),
        ];
    }

    private static function hunterWinRates(MatchAnalyticsFilter $filter): array
    {
        $rows = static::progressions($filter)
            ->join('archived_games', 'archived_games.id', '=', 'archived_player_progressions.archived_game_id')
            ->whereIn('played_character', static::characterValues(Faction::Hunter))
            ->selectRaw('played_character as name, COUNT(*) as games, SUM(archived_games.dominant_faction = ?) as wins', [Faction::Hunter->value])
            ->groupBy('played_character')
            ->get();

        return static::rateRows($rows, 'wins');
    }

    private static function runnerEscapeRates(MatchAnalyticsFilter $filter): array
    {
        $rows = static::progressions($filter)
            ->whereIn('played_character', static::characterValues(Faction::Runner))
            ->selectRaw('played_character as name, COUNT(*) as games, SUM(character_state = ?) as wins', [CharacterState::Escaped->value])
            ->groupBy('played_character')
            ->get();

        return static::rateRows($rows, 'wins');
    }

    /**
     * Pick rate and win rate (Hunter: dominant faction, Scavenger: escaped) of each perk or power.
     */
    private static function loadoutStats(MatchAnalyticsFilter $filter, Faction $faction, string $column): array
    {
        $rows = DB::table('analytics_loadouts as l')
            ->leftJoin('archived_games as g', 'g.id', '=', 'l.analytics_match_id')
            ->leftJoin('archived_player_progressions as p', function ($join) {
                $join->on('p.archived_game_id', '=', 'l.analytics_match_id')->on('p.user_id', '=', 'l.user_id');
            })
            ->where('l.faction', $faction->value)
            ->tap(fn ($q) => $filter->apply($q, 'l.created_at', 'l.analytics_match_id', $faction, 'l.character'))
            ->select('l.'.$column.' as items', 'g.dominant_faction', 'p.character_state')
            ->get();

        $total = $rows->count();
        $hidden = static::ALWAYS_EQUIPPED[$faction->value][$column] ?? [];
        $stats = [];
        foreach ($rows as $row) {
            $won = $faction === Faction::Hunter
                ? $row->dominant_faction === Faction::Hunter->value
                : $row->character_state === CharacterState::Escaped->value;
            $known = $faction === Faction::Hunter ? $row->dominant_faction !== null : $row->character_state !== null;

            foreach (array_unique(json_decode($row->items, true) ?: []) as $item) {
                if (in_array(mb_strtolower($item), $hidden, true)) {
                    continue;
                }
                $stats[$item] ??= ['name' => $item, 'picks' => 0, 'decided' => 0, 'wins' => 0];
                $stats[$item]['picks']++;
                if ($known) {
                    $stats[$item]['decided']++;
                    $stats[$item]['wins'] += $won ? 1 : 0;
                }
            }
        }
        usort($stats, fn ($a, $b) => $b['picks'] <=> $a['picks']);

        return array_map(fn ($s) => [
            'name' => $s['name'],
            'picks' => $s['picks'],
            'pickRate' => static::rate($s['picks'], $total),
            'winRate' => static::rate($s['wins'], $s['decided']),
        ], array_slice($stats, 0, 15));
    }

    private static function weaponAccuracy(MatchAnalyticsFilter $filter): array
    {
        // Hunter weapons only: the Scavenger bow's shots mix arrows and vambrace bolts (see vambraceAccuracy)
        $rows = DB::table('analytics_match_players as p')
            ->leftJoin('analytics_loadouts as l', function ($join) {
                $join->on('l.analytics_match_id', '=', 'p.analytics_match_id')->on('l.user_id', '=', 'p.user_id');
            })
            ->tap(fn ($q) => $filter->apply($q, 'p.created_at', 'p.analytics_match_id', Faction::Hunter, 'l.character'))
            ->where('p.faction', Faction::Hunter->value)
            ->select('p.faction', 'p.weapons')
            ->get();

        $stats = [];
        foreach ($rows as $row) {
            foreach (json_decode($row->weapons, true) ?: [] as $weapon) {
                $name = $weapon['weapon'];
                if ($name === 'BP_Bow_C') {
                    continue;
                }
                $stats[$name] ??= ['name' => static::weaponName($name), 'faction' => $row->faction, 'shots' => 0, 'characterHits' => 0, 'headshots' => 0];
                $stats[$name]['shots'] += $weapon['shots'];
                $stats[$name]['characterHits'] += $weapon['characterHits'];
                $stats[$name]['headshots'] += $weapon['headshots'];
            }
        }
        $stats = array_filter($stats, fn ($s) => $s['shots'] > 0);
        usort($stats, fn ($a, $b) => $b['shots'] <=> $a['shots']);

        return array_map(fn ($s) => [
            ...$s,
            'hitRate' => static::rate($s['characterHits'], $s['shots']),
            'headshotRate' => static::rate($s['headshots'], $s['characterHits']),
        ], array_slice($stats, 0, 15));
    }

    /**
     * Vambrace bolts per power: bolts fired and how many characters they affected (see MatchAnalyticsParser::vambraceBolts).
     */
    private static function vambraceAccuracy(MatchAnalyticsFilter $filter): array
    {
        $rows = DB::table('analytics_match_players as p')
            ->leftJoin('analytics_loadouts as l', function ($join) {
                $join->on('l.analytics_match_id', '=', 'p.analytics_match_id')->on('l.user_id', '=', 'p.user_id');
            })
            ->where('p.faction', Faction::Runner->value)
            ->tap(fn ($q) => $filter->apply($q, 'p.created_at', 'p.analytics_match_id', Faction::Runner, 'l.character'))
            ->selectRaw("l.`character`, l.powers, JSON_EXTRACT(p.raw, '$.resourcesUsage') as resources, JSON_EXTRACT(p.raw, '$.effectsAppliedCounts') as effects")
            ->get();

        $stats = [];
        foreach ($rows as $row) {
            $bolts = MatchAnalyticsParser::vambraceBolts(json_decode($row->resources ?? '[]', true), json_decode($row->effects ?? '[]', true));
            if ($bolts['bolts'] === 0) {
                continue;
            }
            $power = (json_decode($row->powers ?? '[]', true) ?: [])[0] ?? 'Unknown power';
            $name = $row->character ? $power.' ('.static::characterName($row->character).')' : $power;
            $stats[$name] ??= ['name' => $name, 'players' => 0, 'bolts' => 0, 'effects' => 0];
            $stats[$name]['players']++;
            $stats[$name]['bolts'] += $bolts['bolts'];
            $stats[$name]['effects'] += $bolts['effects'];
        }
        usort($stats, fn ($a, $b) => $b['bolts'] <=> $a['bolts']);

        return array_map(fn ($s) => [
            ...$s,
            'hitRate' => static::rate($s['effects'], $s['bolts']),
            'boltsPerMatch' => round($s['bolts'] / $s['players'], 1),
        ], array_slice($stats, 0, 15));
    }

    /**
     * Downs, deaths and chase ends per minute of the match, averaged over the matches with stored events.
     */
    private static function matchTimeline(MatchAnalyticsFilter $filter): array
    {
        $starts = DB::table('analytics_events')
            ->where('event_type', 'gm_match_started')
            ->whereNotNull('event_time')
            ->tap(fn ($q) => $filter->apply($q, 'created_at', 'analytics_match_id'))
            ->groupBy('analytics_match_id')
            ->selectRaw('analytics_match_id, MIN(event_time) as started_at');

        $matches = DB::query()->fromSub($starts, 's')->count();

        $rows = DB::table('analytics_events as e')
            ->joinSub($starts, 's', 's.analytics_match_id', '=', 'e.analytics_match_id')
            ->whereIn('e.event_type', ['gm_player_state_changed', 'gm_player_pursuit_ended'])
            ->whereNotNull('e.event_time')
            ->selectRaw("FLOOR(TIMESTAMPDIFF(SECOND, s.started_at, e.event_time) / 60) as minute,
                CASE
                    WHEN e.event_type = 'gm_player_pursuit_ended' AND JSON_UNQUOTE(JSON_EXTRACT(e.data, '$.pursuit_outcome')) = 'Resolved_Escape' THEN 'chaseEscapes'
                    WHEN JSON_UNQUOTE(JSON_EXTRACT(e.data, '$.health_state')) = 'Downed' THEN 'downs'
                    WHEN JSON_UNQUOTE(JSON_EXTRACT(e.data, '$.health_state')) = 'Dead' THEN 'deaths'
                END as kind, COUNT(*) as events")
            ->groupBy('minute', 'kind')
            ->get();

        $series = ['downs' => [], 'deaths' => [], 'chaseEscapes' => []];
        $last = -1;
        foreach ($rows as $row) {
            $minute = (int) $row->minute;
            if ($minute < 0 || $minute >= static::TIMELINE_MINUTES || ! isset($series[$row->kind])) {
                continue;
            }
            $series[$row->kind][$minute] = (int) $row->events;
            $last = max($last, $minute);
        }

        $labels = range(0, max($last, 0));
        $average = fn (string $kind) => array_map(
            fn (int $minute) => $matches > 0 ? round(($series[$kind][$minute] ?? 0) / $matches, 2) : 0,
            $labels,
        );

        // Whole match, not cut at TIMELINE_MINUTES
        $totals = ['downs' => 0, 'deaths' => 0, 'chaseEscapes' => 0];
        foreach ($rows as $row) {
            if (isset($totals[$row->kind]) && (int) $row->minute >= 0) {
                $totals[$row->kind] += (int) $row->events;
            }
        }

        return [
            'matches' => $matches,
            'averages' => array_map(fn (int $count) => $matches > 0 ? round($count / $matches, 2) : 0, $totals),
            'labels' => $last < 0 ? [] : array_map(fn ($m) => $m.'–'.($m + 1).' min', $labels),
            'downs' => $average('downs'),
            'deaths' => $average('deaths'),
            'chaseEscapes' => $average('chaseEscapes'),
        ];
    }

    /**
     * Blood a Scavenger collected (Resource.ResourceCharge.TypeB.UnsecuredEarned) and delivered (banked), per character.
     */
    private static function bloodPerCharacter(MatchAnalyticsFilter $filter): array
    {
        $rows = DB::table('analytics_match_players as p')
            ->leftJoin('analytics_loadouts as l', function ($join) {
                $join->on('l.analytics_match_id', '=', 'p.analytics_match_id')->on('l.user_id', '=', 'p.user_id');
            })
            ->where('p.faction', Faction::Runner->value)
            ->tap(fn ($q) => $filter->apply($q, 'p.created_at', 'p.analytics_match_id', Faction::Runner, 'l.character'))
            ->selectRaw("l.`character`, p.blood_banked, JSON_EXTRACT(p.raw, '$.resourcesUsage') as resources")
            ->get();

        $stats = [];
        foreach ($rows as $row) {
            $collected = 0;
            foreach (json_decode($row->resources ?? '[]', true) ?: [] as $resource) {
                if (($resource['type'] ?? null) === 'Resource.ResourceCharge.TypeB.UnsecuredEarned') {
                    $collected += (int) ($resource['amount'] ?? 0);
                }
            }
            $name = $row->character ? static::characterName($row->character) : 'Unknown';
            $stats[$name] ??= ['name' => $name, 'players' => 0, 'collected' => 0, 'delivered' => 0];
            $stats[$name]['players']++;
            $stats[$name]['collected'] += $collected;
            $stats[$name]['delivered'] += (int) $row->blood_banked;
        }
        usort($stats, fn ($a, $b) => $b['players'] <=> $a['players']);

        $all = ['players' => array_sum(array_column($stats, 'players')), 'collected' => array_sum(array_column($stats, 'collected')), 'delivered' => array_sum(array_column($stats, 'delivered'))];
        $row = fn (array $s) => [
            'name' => $s['name'] ?? 'All Scavengers',
            'players' => $s['players'],
            'collected' => $s['players'] > 0 ? round($s['collected'] / $s['players'], 1) : 0,
            'delivered' => $s['players'] > 0 ? round($s['delivered'] / $s['players'], 1) : 0,
            'deliveryRate' => static::rate($s['delivered'], $s['collected']),
        ];

        return $all['players'] > 0 ? [$row($all), ...array_map($row, $stats)] : [];
    }

    /**
     * Players that quit a match (has_quit of the end of match call), per day and faction.
     */
    private static function disconnectsPerDay(MatchAnalyticsFilter $filter): array
    {
        $rows = static::progressions($filter)
            ->selectRaw('DATE(created_at) as day, played_character, COUNT(*) as players, SUM(has_quit) as quits')
            ->groupBy('day', 'played_character')
            ->orderBy('day')
            ->get();

        $hunters = static::characterValues(Faction::Hunter);
        $days = [];
        foreach ($rows as $row) {
            $faction = in_array($row->played_character, $hunters, true) ? 'hunter' : 'runner';
            $days[$row->day] ??= ['hunter' => [0, 0], 'runner' => [0, 0]];
            $days[$row->day][$faction][0] += (int) $row->quits;
            $days[$row->day][$faction][1] += (int) $row->players;
        }

        return [
            'labels' => array_keys($days),
            'quits' => array_values(array_map(fn ($d) => $d['hunter'][0] + $d['runner'][0], $days)),
            'hunterRate' => array_values(array_map(fn ($d) => static::rate($d['hunter'][0], $d['hunter'][1]), $days)),
            'runnerRate' => array_values(array_map(fn ($d) => static::rate($d['runner'][0], $d['runner'][1]), $days)),
        ];
    }

    /**
     * Match length per match size. The size comes from the match configuration (stored since 2026-12-12); for older
     * matches it falls back to the player counts the game reported, marked as such.
     */
    private static function durationsByMatchSize(MatchAnalyticsFilter $filter): array
    {
        $rows = DB::table('analytics_matches as m')
            ->leftJoin('archived_games as g', 'g.id', '=', 'm.id')
            ->tap(fn ($q) => $filter->apply($q, 'm.created_at', 'm.id'))
            ->whereNotNull('m.round_length')
            ->select('g.hunters', 'g.runners', 'm.hunter_count', 'm.runner_count', 'm.round_length')
            ->get();

        $sizes = [];
        foreach ($rows as $row) {
            if ($row->hunters !== null && $row->runners !== null) {
                $key = $row->hunters.'v'.$row->runners;
            } elseif ($row->hunter_count !== null && $row->runner_count !== null) {
                $key = $row->hunter_count.'v'.$row->runner_count.' (players)';
            } else {
                continue;
            }
            $sizes[$key][] = (int) $row->round_length;
        }
        ksort($sizes, SORT_NATURAL);

        $result = [];
        foreach ($sizes as $key => $lengths) {
            sort($lengths);
            $count = count($lengths);
            $middle = intdiv($count, 2);
            $result[] = [
                'name' => $key,
                'games' => $count,
                'average' => (int) round(array_sum($lengths) / $count),
                'median' => $count % 2 ? $lengths[$middle] : (int) round(($lengths[$middle - 1] + $lengths[$middle]) / 2),
                'shortest' => $lengths[0],
                'longest' => $lengths[$count - 1],
            ];
        }

        return $result;
    }

    /**
     * Average experience and currencies a player earned per match without match bonuses, and what was paid out.
     * Only matches archived since 2026-12-12 know the amount without bonuses.
     */
    private static function gainsPerMatch(MatchAnalyticsFilter $filter): array
    {
        $rows = static::progressions($filter)
            ->whereNotNull('base_experience')
            ->selectRaw('played_character, COUNT(*) as players,
                SUM(base_experience) as base_xp, SUM(base_currency_a) as base_a, SUM(base_currency_b) as base_b, SUM(base_currency_c) as base_c,
                SUM(gained_experience) as paid_xp, SUM(gained_currency_a) as paid_a, SUM(gained_currency_b) as paid_b, SUM(gained_currency_c) as paid_c')
            ->groupBy('played_character')
            ->get();

        $hunters = static::characterValues(Faction::Hunter);
        $fields = ['players', 'base_xp', 'base_a', 'base_b', 'base_c', 'paid_xp', 'paid_a', 'paid_b', 'paid_c'];
        $sums = ['Hunter' => array_fill_keys($fields, 0), 'Scavenger' => array_fill_keys($fields, 0)];
        foreach ($rows as $row) {
            $faction = in_array($row->played_character, $hunters, true) ? 'Hunter' : 'Scavenger';
            foreach ($fields as $field) {
                $sums[$faction][$field] += (int) $row->{$field};
            }
        }

        $average = fn (array $s, string $field) => $s['players'] > 0 ? (int) round($s[$field] / $s['players']) : 0;
        $result = [];
        foreach ($sums as $faction => $s) {
            if ($s['players'] === 0) {
                continue;
            }
            $result[] = [
                'name' => $faction,
                'players' => $s['players'],
                'experience' => $average($s, 'base_xp'),
                'iron' => $average($s, 'base_a'),
                'bloodCells' => $average($s, 'base_b'),
                'ink' => $average($s, 'base_c'),
                'paidExperience' => $average($s, 'paid_xp'),
                'paidIron' => $average($s, 'paid_a'),
                'paidBloodCells' => $average($s, 'paid_b'),
                'paidInk' => $average($s, 'paid_c'),
            ];
        }

        return $result;
    }

    /**
     * Matches per game mode (match configuration), with every enabled configuration so unplayed ones show too.
     * The configuration is stored on archived games since 2026-12-12.
     */
    private static function gameModes(MatchAnalyticsFilter $filter): array
    {
        $rows = DB::table('archived_games as g')
            ->leftJoin('analytics_matches as m', 'm.id', '=', 'g.id')
            ->tap(fn ($q) => $filter->apply($q, 'g.created_at', 'g.id'))
            ->whereNotNull('g.match_configuration')
            ->selectRaw('g.match_configuration as name, COUNT(*) as games, SUM(g.dominant_faction = ?) as wins, AVG(m.round_length) as length', [Faction::Hunter->value])
            ->groupBy('g.match_configuration')
            ->get()
            ->keyBy('name');

        $total = (int) $rows->sum('games');
        $names = array_unique([
            ...DB::table('match_configurations')->where('enabled', true)->orderBy('name')->pluck('name')->all(),
            ...$rows->keys()->all(),
        ]);

        $modes = array_map(function (string $name) use ($rows, $total) {
            $row = $rows->get($name);
            $games = (int) ($row->games ?? 0);

            return [
                'name' => $name,
                'games' => $games,
                'share' => static::rate($games, $total),
                'winRate' => static::rate((int) ($row->wins ?? 0), $games),
                'averageLength' => (int) round((float) ($row->length ?? 0)),
            ];
        }, $names);
        usort($modes, fn ($a, $b) => [$b['games'], $a['name']] <=> [$a['games'], $b['name']]);

        return $modes;
    }

    /**
     * Every map of the pool with its share of the matches, Hunter win rate and average length.
     */
    private static function maps(MatchAnalyticsFilter $filter): array
    {
        $rows = DB::table('analytics_matches as m')
            ->leftJoin('archived_games as g', 'g.id', '=', 'm.id')
            ->tap(fn ($q) => $filter->apply($q, 'm.created_at', 'm.id'))
            ->whereNotNull('m.biome')
            ->selectRaw('m.biome as name, COUNT(*) as games, SUM(g.dominant_faction = ?) as wins, SUM(g.id IS NOT NULL) as decided, AVG(m.round_length) as length', [Faction::Hunter->value])
            ->groupBy('m.biome')
            ->get()
            ->keyBy('name');

        $total = (int) $rows->sum('games');
        $biomes = array_unique([...static::MAP_POOL, ...$rows->keys()->all()]);

        $maps = array_map(function (string $biome) use ($rows, $total) {
            $row = $rows->get($biome);
            $games = (int) ($row->games ?? 0);

            return [
                'name' => static::biomeName($biome),
                'games' => $games,
                'share' => static::rate($games, $total),
                'winRate' => static::rate((int) ($row->wins ?? 0), (int) ($row->decided ?? 0)),
                'averageLength' => (int) round((float) ($row->length ?? 0)),
            ];
        }, $biomes);
        usort($maps, fn ($a, $b) => [$b['games'], $a['name']] <=> [$a['games'], $b['name']]);

        return $maps;
    }

    private static function exitReasons(MatchAnalyticsFilter $filter): array
    {
        return $filter->apply(DB::table('analytics_matches'), 'created_at', 'id')
            ->selectRaw("COALESCE(exit_open_reason, 'Not opened') as name, COUNT(*) as games")
            ->groupBy('name')
            ->orderByDesc('games')
            ->get()
            ->map(fn ($r) => ['name' => $r->name, 'games' => (int) $r->games])
            ->all();
    }

    /** Biome_Definition_ARC_BlastFurnace -> ARC Blast Furnace */
    public static function biomeName(string $biome): string
    {
        $name = preg_replace('/^Biome_Definition_/', '', $biome);
        $name = str_replace('_', ' ', $name);

        return trim(preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', $name));
    }

    /** BP_AssaultRifle_C -> Assault Rifle */
    public static function weaponName(string $weapon): string
    {
        $name = preg_replace(['/^BP_/', '/_C$/'], '', $weapon);
        $name = str_replace('_', ' ', $name);

        return trim(preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', $name));
    }

    private static function progressions(MatchAnalyticsFilter $filter)
    {
        return DB::table('archived_player_progressions')
            ->tap(fn ($q) => $filter->apply($q, 'archived_player_progressions.created_at', 'archived_player_progressions.archived_game_id'));
    }

    /** @return string[] */
    private static function characterValues(Faction $faction): array
    {
        return array_map(fn (Hunter|Runner $c) => $c->value, $faction->getCharacterList());
    }

    private static function rateRows($rows, string $winColumn): array
    {
        $total = (int) $rows->sum('games');

        return $rows->map(fn ($r) => [
            'name' => static::characterName($r->name),
            'games' => (int) $r->games,
            // share of all played characters of the faction
            'pickRate' => static::rate((int) $r->games, $total),
            'winRate' => static::rate((int) $r->{$winColumn}, (int) $r->games),
        ])->sortByDesc('games')->values()->all();
    }

    private static function rate(int $part, int $total): ?float
    {
        return $total > 0 ? round($part / $total * 100, 1) : null;
    }
}
