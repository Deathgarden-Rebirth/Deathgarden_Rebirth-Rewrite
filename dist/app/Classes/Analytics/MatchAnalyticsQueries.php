<?php

namespace App\Classes\Analytics;

use App\Enums\Game\CharacterState;
use App\Enums\Game\Faction;
use App\Enums\Game\Hunter;
use App\Enums\Game\Runner;
use App\Models\Admin\Analytics\AnalyticsEvent;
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
    public const PERIODS = [7 => 'Last 7 days', 30 => 'Last 30 days', 90 => 'Last 90 days', 0 => 'All time'];

    public const HEATMAP_LAYERS = [
        'downs' => 'Downs',
        'deaths' => 'Deaths',
        'loot' => 'Loot taken',
        'chases' => 'Chase ends (Hunter position)',
    ];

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
    ];

    public static function characterName(string $character): string
    {
        return static::CHARACTER_NAMES[$character] ?? $character;
    }

    /**
     * Everything the page shows, cached for a few minutes per period.
     */
    public static function summary(int $days): array
    {
        $days = array_key_exists($days, static::PERIODS) ? $days : 30;

        return Cache::remember('match-analytics-summary:'.$days, static::CACHE_SECONDS, function () use ($days) {
            $since = $days > 0 ? Carbon::now()->subDays($days) : null;

            return [
                'kpis' => static::kpis($since),
                'matchesPerDay' => static::matchesPerDay($since),
                'hunters' => static::hunterWinRates($since),
                'runners' => static::runnerEscapeRates($since),
                'hunterPerks' => static::loadoutStats($since, Faction::Hunter, 'perks'),
                'runnerPerks' => static::loadoutStats($since, Faction::Runner, 'perks'),
                'hunterPowers' => static::loadoutStats($since, Faction::Hunter, 'powers'),
                'runnerPowers' => static::loadoutStats($since, Faction::Runner, 'powers'),
                'weapons' => static::weaponAccuracy($since),
                'maps' => static::maps($since),
                'exitReasons' => static::exitReasons($since),
                'generatedAt' => Carbon::now()->toDateTimeString(),
            ];
        });
    }

    private static function kpis(?Carbon $since): array
    {
        $games = DB::table('archived_games')->when($since, fn ($q) => $q->where('created_at', '>=', $since));
        $matches = (clone $games)->count();
        $hunterWins = (clone $games)->where('dominant_faction', Faction::Hunter->value)->count();

        $runners = static::progressions($since)->whereIn('played_character', static::characterValues(Faction::Runner));
        $runnerCount = (clone $runners)->count();
        $escapes = (clone $runners)->where('character_state', CharacterState::Escaped->value)->count();

        $analytics = DB::table('analytics_matches')->when($since, fn ($q) => $q->where('created_at', '>=', $since));

        return [
            'matches' => $matches,
            'analyticsMatches' => (clone $analytics)->count(),
            'hunterWinRate' => static::rate($hunterWins, $matches),
            'escapeRate' => static::rate($escapes, $runnerCount),
            'averageLength' => (int) round((float) (clone $analytics)->avg('round_length')),
        ];
    }

    private static function matchesPerDay(?Carbon $since): array
    {
        $rows = DB::table('archived_games')
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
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

    private static function hunterWinRates(?Carbon $since): array
    {
        $rows = static::progressions($since)
            ->join('archived_games', 'archived_games.id', '=', 'archived_player_progressions.archived_game_id')
            ->whereIn('played_character', static::characterValues(Faction::Hunter))
            ->selectRaw('played_character as name, COUNT(*) as games, SUM(archived_games.dominant_faction = ?) as wins', [Faction::Hunter->value])
            ->groupBy('played_character')
            ->get();

        return static::rateRows($rows, 'wins');
    }

    private static function runnerEscapeRates(?Carbon $since): array
    {
        $rows = static::progressions($since)
            ->whereIn('played_character', static::characterValues(Faction::Runner))
            ->selectRaw('played_character as name, COUNT(*) as games, SUM(character_state = ?) as wins', [CharacterState::Escaped->value])
            ->groupBy('played_character')
            ->get();

        return static::rateRows($rows, 'wins');
    }

    /**
     * Pick rate and win rate (Hunter: dominant faction, Scavenger: escaped) of each perk or power.
     */
    private static function loadoutStats(?Carbon $since, Faction $faction, string $column): array
    {
        $rows = DB::table('analytics_loadouts as l')
            ->leftJoin('archived_games as g', 'g.id', '=', 'l.analytics_match_id')
            ->leftJoin('archived_player_progressions as p', function ($join) {
                $join->on('p.archived_game_id', '=', 'l.analytics_match_id')->on('p.user_id', '=', 'l.user_id');
            })
            ->where('l.faction', $faction->value)
            ->when($since, fn ($q) => $q->where('l.created_at', '>=', $since))
            ->select('l.'.$column.' as items', 'g.dominant_faction', 'p.character_state')
            ->get();

        $total = $rows->count();
        $stats = [];
        foreach ($rows as $row) {
            $won = $faction === Faction::Hunter
                ? $row->dominant_faction === Faction::Hunter->value
                : $row->character_state === CharacterState::Escaped->value;
            $known = $faction === Faction::Hunter ? $row->dominant_faction !== null : $row->character_state !== null;

            foreach (array_unique(json_decode($row->items, true) ?: []) as $item) {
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

    private static function weaponAccuracy(?Carbon $since): array
    {
        $rows = DB::table('analytics_match_players')
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->select('faction', 'weapons')
            ->get();

        $stats = [];
        foreach ($rows as $row) {
            foreach (json_decode($row->weapons, true) ?: [] as $weapon) {
                $name = $weapon['weapon'];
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
            // Bows can hit several targets per shot, so this can go above 100%
            'hitRate' => static::rate($s['characterHits'], $s['shots']),
            'headshotRate' => static::rate($s['headshots'], $s['characterHits']),
        ], array_slice($stats, 0, 15));
    }

    private static function maps(?Carbon $since): array
    {
        $rows = DB::table('analytics_matches as m')
            ->leftJoin('archived_games as g', 'g.id', '=', 'm.id')
            ->when($since, fn ($q) => $q->where('m.created_at', '>=', $since))
            ->whereNotNull('m.biome')
            ->selectRaw('m.biome as name, COUNT(*) as games, SUM(g.dominant_faction = ?) as wins, AVG(m.round_length) as length', [Faction::Hunter->value])
            ->groupBy('m.biome')
            ->orderByDesc('games')
            ->get();

        return $rows->map(fn ($r) => [
            'name' => static::biomeName($r->name),
            'games' => (int) $r->games,
            'winRate' => static::rate((int) $r->wins, (int) $r->games),
            'averageLength' => (int) round((float) $r->length),
        ])->all();
    }

    private static function exitReasons(?Carbon $since): array
    {
        return DB::table('analytics_matches')
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->selectRaw("COALESCE(exit_open_reason, 'Not opened') as name, COUNT(*) as games")
            ->groupBy('name')
            ->orderByDesc('games')
            ->get()
            ->map(fn ($r) => ['name' => $r->name, 'games' => (int) $r->games])
            ->all();
    }

    /**
     * Biomes that have stored events, for the heatmap selector.
     *
     * @return array<string, string> biome definition => readable name
     */
    public static function heatmapBiomes(): array
    {
        return Cache::remember('match-analytics-biomes', static::CACHE_SECONDS, function () {
            return AnalyticsEvent::where('event_type', 'gm_world_built')
                ->selectRaw("DISTINCT JSON_UNQUOTE(JSON_EXTRACT(data, '$.biome_name')) as biome")
                ->pluck('biome')
                ->filter()
                ->sort()
                ->mapWithKeys(fn ($biome) => [$biome => static::biomeName($biome)])
                ->all();
        });
    }

    /**
     * Map positions (x, y in Unreal units) of one heatmap layer on one biome. Limited to the newest points.
     *
     * @return array<int, array{0: float, 1: float}>
     */
    public static function heatmapPoints(string $biome, string $layer, int $limit = 20000): array
    {
        if (! array_key_exists($layer, static::HEATMAP_LAYERS)) {
            return [];
        }

        $matchIds = AnalyticsEvent::where('event_type', 'gm_world_built')
            ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(data, '$.biome_name')) = ?", [$biome])
            ->select('analytics_match_id');

        $query = AnalyticsEvent::whereIn('analytics_match_id', $matchIds)
            ->whereNotNull('pos_x')
            ->whereNotNull('pos_y');

        match ($layer) {
            'downs' => $query->where('event_type', 'gm_player_state_changed')
                ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(data, '$.health_state')) = 'Downed'"),
            'deaths' => $query->where('event_type', 'gm_player_state_changed')
                ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(data, '$.health_state')) = 'Dead'"),
            'loot' => $query->where('event_type', 'gm_player_resource_looted'),
            'chases' => $query->where('event_type', 'gm_player_pursuit_ended'),
        };

        return $query->orderByDesc('id')
            ->limit($limit)
            ->get(['pos_x', 'pos_y'])
            ->map(fn ($e) => [round($e->pos_x), round($e->pos_y)])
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

    private static function progressions(?Carbon $since)
    {
        return DB::table('archived_player_progressions')
            ->when($since, fn ($q) => $q->where('archived_player_progressions.created_at', '>=', $since));
    }

    /** @return string[] */
    private static function characterValues(Faction $faction): array
    {
        return array_map(fn (Hunter|Runner $c) => $c->value, $faction->getCharacterList());
    }

    private static function rateRows($rows, string $winColumn): array
    {
        return $rows->map(fn ($r) => [
            'name' => static::characterName($r->name),
            'games' => (int) $r->games,
            'winRate' => static::rate((int) $r->{$winColumn}, (int) $r->games),
        ])->sortByDesc('games')->values()->all();
    }

    private static function rate(int $part, int $total): ?float
    {
        return $total > 0 ? round($part / $total * 100, 1) : null;
    }
}
