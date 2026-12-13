<?php

namespace App\Classes\Career;

use App\Classes\Analytics\MatchAnalyticsQueries;
use App\Enums\Game\Characters;
use App\Enums\Game\CharacterState;
use App\Enums\Game\Faction;
use App\Models\User\PlayerData;
use App\Models\User\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Everything the public career profile page shows for one player, read from the match archive
 * (archived_player_progressions / archived_games, every match since mid-2024), the match analytics
 * tables (detailed stats, only matches since the analytics went live) and the current progression.
 *
 * Read-only: nothing here creates player data, so looking at a profile never changes an account.
 */
class CareerProfile
{
    const CACHE_SECONDS = 300;

    /**
     * Character renders (256x256, transparent) in public/img/characters, by Characters value.
     * Characters without a render show their initials.
     */
    const CHARACTER_IMAGES = [
        'Stalker' => 'Stalker.webp',
        'Poacher' => 'Poacher.webp',
        'Mass' => 'Veteran.webp',
        'Smoke' => 'Fog.webp',
        'Ink' => 'Inked.webp',
        'Ghost' => 'Ghost.webp',
        'Sawbones' => 'Sawbones.webp',
        'Switch' => 'Switch.webp',
        'Dash' => 'Dash.webp',
        'Runner' => 'Deadfall.webp',
    ];

    const RECENT_MATCHES = 10;

    public static function cacheKey(User $user): string
    {
        return 'career-profile:'.$user->id;
    }

    public static function forget(User $user): void
    {
        Cache::forget(static::cacheKey($user));
    }

    /**
     * Only plain arrays are cached (objects need allow-listing in cache.serializable_classes).
     */
    public static function build(User $user): array
    {
        return Cache::remember(static::cacheKey($user), static::CACHE_SECONDS, fn () => [
            'progression' => static::progression($user),
            'totals' => static::totals($user),
            'characters' => static::characters($user),
            'combat' => static::combat($user),
            'recent' => static::recentMatches($user),
            'generatedAt' => Carbon::now()->toIso8601String(),
        ]);
    }

    public static function characterName(string $character): string
    {
        return MatchAnalyticsQueries::characterName($character);
    }

    public static function characterImage(string $character): ?string
    {
        $file = static::CHARACTER_IMAGES[$character] ?? null;

        return $file !== null ? asset('img/characters/'.$file) : null;
    }

    public static function isHunter(string $character): bool
    {
        return Characters::tryFrom($character)?->isHunter() ?? false;
    }

    /** Faction levels and character levels as the game has them now. */
    private static function progression(User $user): array
    {
        $playerData = PlayerData::where('user_id', $user->id)->first();

        if ($playerData === null) {
            return ['runnerLevel' => 1, 'hunterLevel' => 1, 'characters' => []];
        }

        $characters = DB::table('character_data')
            ->where('player_data_id', $playerData->id)
            ->get(['character', 'level', 'prestige_level'])
            ->mapWithKeys(fn ($row) => [$row->character => [
                'level' => (int) $row->level,
                'prestige' => (int) $row->prestige_level,
            ]])
            ->all();

        return [
            'runnerLevel' => (int) $playerData->runner_faction_level,
            'hunterLevel' => (int) $playerData->hunter_faction_level,
            'characters' => $characters,
        ];
    }

    /**
     * Matches per faction and their outcomes. A Scavenger wins by escaping, a Hunter when the match
     * ends with the Hunter faction dominant.
     */
    private static function totals(User $user): array
    {
        $hunters = static::characterValues(Faction::Hunter);

        $row = DB::table('archived_player_progressions as p')
            ->leftJoin('archived_games as g', 'g.id', '=', 'p.archived_game_id')
            ->where('p.user_id', $user->id)
            ->selectRaw('COUNT(*) as matches')
            ->selectRaw('MIN(p.created_at) as first_match, MAX(p.created_at) as last_match')
            ->selectRaw('SUM(p.has_quit) as quits')
            ->selectRaw('SUM(p.gained_experience) as experience')
            ->selectRaw('SUM(CASE WHEN p.played_character IN ('.static::placeholders($hunters).') THEN 1 ELSE 0 END) as hunter_matches', $hunters)
            ->selectRaw('SUM(CASE WHEN p.played_character IN ('.static::placeholders($hunters).') AND g.dominant_faction = ? THEN 1 ELSE 0 END) as hunter_wins', [...$hunters, Faction::Hunter->value])
            ->selectRaw('SUM(CASE WHEN p.played_character NOT IN ('.static::placeholders($hunters).') AND p.character_state = ? THEN 1 ELSE 0 END) as escapes', [...$hunters, CharacterState::Escaped->value])
            ->first();

        $matches = (int) ($row->matches ?? 0);
        $hunterMatches = (int) ($row->hunter_matches ?? 0);
        $runnerMatches = $matches - $hunterMatches;

        // Match length is only known for matches with analytics
        $time = DB::table('archived_player_progressions as p')
            ->join('analytics_matches as m', 'm.id', '=', 'p.archived_game_id')
            ->where('p.user_id', $user->id)
            ->whereNotNull('m.round_length')
            ->selectRaw('COUNT(*) as matches')
            ->selectRaw('SUM(m.round_length) as seconds')
            ->selectRaw('SUM(CASE WHEN p.played_character IN ('.static::placeholders($hunters).') THEN m.round_length ELSE 0 END) as hunter_seconds', $hunters)
            ->first();

        return [
            'matches' => $matches,
            'runnerMatches' => $runnerMatches,
            'hunterMatches' => $hunterMatches,
            'escapes' => (int) ($row->escapes ?? 0),
            'hunterWins' => (int) ($row->hunter_wins ?? 0),
            'escapeRate' => static::rate((int) ($row->escapes ?? 0), $runnerMatches),
            'hunterWinRate' => static::rate((int) ($row->hunter_wins ?? 0), $hunterMatches),
            'quitRate' => static::rate((int) ($row->quits ?? 0), $matches),
            'experience' => (int) ($row->experience ?? 0),
            'firstMatch' => $row->first_match,
            'lastMatch' => $row->last_match,
            'timedMatches' => (int) ($time->matches ?? 0),
            'seconds' => (int) ($time->seconds ?? 0),
            'hunterSeconds' => (int) ($time->hunter_seconds ?? 0),
            'runnerSeconds' => (int) ($time->seconds ?? 0) - (int) ($time->hunter_seconds ?? 0),
        ];
    }

    /** One entry per playable character (unplayed ones with 0 matches), most played first. */
    private static function characters(User $user): array
    {
        $rows = DB::table('archived_player_progressions as p')
            ->leftJoin('archived_games as g', 'g.id', '=', 'p.archived_game_id')
            ->leftJoin('analytics_matches as m', 'm.id', '=', 'p.archived_game_id')
            ->where('p.user_id', $user->id)
            ->groupBy('p.played_character')
            ->selectRaw('p.played_character as character_name, COUNT(*) as matches')
            ->selectRaw('SUM(p.character_state = ?) as escapes', [CharacterState::Escaped->value])
            ->selectRaw('SUM(g.dominant_faction = ?) as hunter_wins', [Faction::Hunter->value])
            ->selectRaw('SUM(COALESCE(m.round_length, 0)) as seconds')
            ->get()
            ->keyBy('character_name');

        $progression = static::progression($user)['characters'];
        $all = array_map(
            fn ($c) => $c->value,
            [...Faction::Hunter->getCharacterList(), ...Faction::Runner->getCharacterList()],
        );

        return collect($all)->map(function (string $character) use ($rows, $progression) {
            $row = $rows->get($character);
            $isHunter = static::isHunter($character);
            $matches = (int) ($row->matches ?? 0);
            $wins = $isHunter ? (int) ($row->hunter_wins ?? 0) : (int) ($row->escapes ?? 0);

            return [
                'character' => $character,
                'name' => static::characterName($character),
                'image' => static::characterImage($character),
                'isHunter' => $isHunter,
                'matches' => $matches,
                'wins' => $wins,
                'winRate' => static::rate($wins, $matches),
                'seconds' => (int) ($row->seconds ?? 0),
                'level' => $progression[$character]['level'] ?? 1,
                'prestige' => $progression[$character]['prestige'] ?? 0,
            ];
        })->sortBy([['matches', 'desc'], ['name', 'asc']])->values()->all();
    }

    /**
     * Combat stats from match analytics. "downs" means downs dealt for a Hunter and times downed for a Scavenger,
     * so the two factions are summed apart.
     */
    private static function combat(User $user): array
    {
        $base = fn (string $faction) => DB::table('analytics_match_players')
            ->where('user_id', $user->id)
            ->where('faction', $faction);

        $hunter = $base('Hunter')
            ->selectRaw('COUNT(*) as matches, SUM(downs) as downs, SUM(executions) as executions')
            ->selectRaw('SUM(shots_fired) as shots, SUM(character_hits) as hits, SUM(headshots) as headshots')
            ->selectRaw('MAX(downs) as best_downs, MAX(executions) as best_executions')
            ->first();

        $runner = $base('Runner')
            ->selectRaw('COUNT(*) as matches, SUM(revives) as revives, SUM(damage_to_hunter) as damage')
            ->selectRaw('SUM(blood_banked) as blood, SUM(chases) as chases, SUM(chases_escaped) as chases_escaped, SUM(downs) as downed')
            ->selectRaw('SUM(shots_fired) as shots, SUM(character_hits) as hits')
            ->selectRaw('MAX(revives) as best_revives, MAX(damage_to_hunter) as best_damage, MAX(blood_banked) as best_blood')
            ->first();

        $since = DB::table('analytics_match_players')->where('user_id', $user->id)->min('created_at');

        return [
            'since' => $since,
            'hunter' => [
                'matches' => (int) ($hunter->matches ?? 0),
                'downs' => (int) ($hunter->downs ?? 0),
                'executions' => (int) ($hunter->executions ?? 0),
                'headshots' => (int) ($hunter->headshots ?? 0),
                'accuracy' => static::rate((int) ($hunter->hits ?? 0), (int) ($hunter->shots ?? 0)),
                'bestDowns' => (int) ($hunter->best_downs ?? 0),
                'bestExecutions' => (int) ($hunter->best_executions ?? 0),
            ],
            'runner' => [
                'matches' => (int) ($runner->matches ?? 0),
                'revives' => (int) ($runner->revives ?? 0),
                'damage' => (int) ($runner->damage ?? 0),
                'blood' => (int) ($runner->blood ?? 0),
                'downed' => (int) ($runner->downed ?? 0),
                'chasesEscaped' => (int) ($runner->chases_escaped ?? 0),
                'chaseEscapeRate' => static::rate((int) ($runner->chases_escaped ?? 0), (int) ($runner->chases ?? 0)),
                'accuracy' => static::rate((int) ($runner->hits ?? 0), (int) ($runner->shots ?? 0)),
                'bestRevives' => (int) ($runner->best_revives ?? 0),
                'bestDamage' => (int) ($runner->best_damage ?? 0),
                'bestBlood' => (int) ($runner->best_blood ?? 0),
            ],
        ];
    }

    private static function recentMatches(User $user): array
    {
        return DB::table('archived_player_progressions as p')
            ->leftJoin('archived_games as g', 'g.id', '=', 'p.archived_game_id')
            ->leftJoin('analytics_matches as m', 'm.id', '=', 'p.archived_game_id')
            ->where('p.user_id', $user->id)
            ->orderByDesc('p.created_at')
            ->limit(static::RECENT_MATCHES)
            ->get(['p.played_character', 'p.character_state', 'p.has_quit', 'p.gained_experience', 'p.created_at', 'g.dominant_faction', 'm.biome', 'm.round_length'])
            ->map(function ($row) {
                $character = (string) $row->played_character;
                $isHunter = static::isHunter($character);

                if ($row->has_quit) {
                    $result = 'Left';
                } elseif ($isHunter) {
                    $result = $row->dominant_faction === Faction::Hunter->value ? 'Victory' : 'Defeat';
                } else {
                    $result = $row->character_state === CharacterState::Escaped->value ? 'Escaped' : 'Died';
                }

                return [
                    'character' => $character,
                    'name' => static::characterName($character),
                    'image' => static::characterImage($character),
                    'isHunter' => $isHunter,
                    'result' => $result,
                    'won' => in_array($result, ['Victory', 'Escaped'], true),
                    'experience' => (int) $row->gained_experience,
                    'map' => $row->biome !== null ? MatchAnalyticsQueries::biomeName($row->biome) : null,
                    'seconds' => $row->round_length !== null ? (int) $row->round_length : null,
                    'playedAt' => $row->created_at,
                ];
            })->all();
    }

    /** Percentage with one decimal, null when there is nothing to divide by. */
    private static function rate(int $part, int $total): ?float
    {
        return $total > 0 ? round($part / $total * 100, 1) : null;
    }

    /** @return string[] */
    private static function characterValues(Faction $faction): array
    {
        return array_map(fn ($c) => $c->value, $faction->getCharacterList());
    }

    private static function placeholders(array $values): string
    {
        return implode(',', array_fill(0, count($values), '?'));
    }
}
