<?php

namespace App\Services\Matchmaking;

use App\Enums\Game\Matchmaking\MatchmakingSide;
use App\Enums\Game\Matchmaking\MatchStatus;
use App\Models\Admin\MatchmakingSettings;
use App\Models\Game\Matchmaking\ArenaMap;
use App\Models\Game\Matchmaking\Game;
use App\Models\Game\Matchmaking\MatchConfiguration;
use App\Models\Game\Matchmaking\MatchConfigurationMap;
use App\Models\Game\Matchmaking\QueuedPlayer;
use App\Models\User\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The map vote of a match.
 *
 * With the vote switched on (Match Configuration page), a found match is held back: every player keeps getting "Queued"
 * from the queue while the game shows the vote. When the vote closes, the map is drawn (every vote is a ticket, the
 * Hunter's counts more), the result is shown for a few seconds, and then the match starts like any other: the Hunter
 * opens the lobby with the match configuration of the drawn map.
 *
 * Nobody has to vote and nobody is waited for. A player whose game crashed during the vote stays in the match like in
 * any other started match, so the match starts with everyone and the usual matchmaking fills a slot that became free.
 */
class MapVoteService
{
    /** Number of map cards. The vote needs that many different maps */
    public const CARDS = 3;

    /** The "Random map" option, after the map cards */
    public const RANDOM = 3;

    /** How long after the match start the result is still handed to the game (it shows it until the arena loads) */
    public const RESULT_VISIBLE_SECONDS = 90;

    /** The lock of the matchmaking queue (MatchmakingController::QUEUE_LOCK). */
    private const QUEUE_LOCK = 'queuedPlayers';

    private const LEFT_KEY = 'mapVoteLeft:';

    /** How long the game has to send the queue request that gets refused. */
    private const LEFT_SECONDS = 30;

    private const LOCK = 'mapVote:';

    public function enabled(): bool
    {
        return MatchmakingSettings::get()->mapVoteEnabled;
    }

    /**
     * Starts the vote of a new match. False: the vote is off or the configuration has too few maps, the match starts
     * the normal way.
     */
    public function start(Game $game): bool
    {
        if (! $this->enabled() || $game->matchConfiguration === null)
            return false;

        $candidates = $this->drawCandidates($this->pool($game->matchConfiguration));
        if ($candidates === null)
            return false;

        $game->vote_candidates = $candidates->pluck('id')->all();
        $game->vote_ends_at = now()->addSeconds(max(5, MatchmakingSettings::get()->mapVoteDuration));
        $game->vote_result = null;
        $game->vote_release_at = null;
        $game->save();

        return true;
    }

    /**
     * True while the players vote or look at the result. The match must not start yet.
     */
    public function holdsMatch(Game $game): bool
    {
        if ($game->vote_candidates === null)
            return false;

        return $game->vote_release_at === null || now()->lt($game->vote_release_at);
    }

    /**
     * Closes the vote when its time is up or every player is ready. Called by everything that looks at the match
     * (queue, vote screen, matchmaking and cleanup commands), so it does not depend on one player or one command.
     */
    public function closeIfDue(Game $game): void
    {
        if ($game->vote_candidates === null || $game->vote_result !== null)
            return;

        if (now()->lt($game->vote_ends_at) && ! $this->everyoneReady($game))
            return;

        try {
            Cache::lock(self::LOCK.$game->id, 10)->block(5, function () use ($game) {
                $game->refresh();
                if ($game->vote_candidates !== null && $game->vote_result === null)
                    $this->close($game);
            });
        } catch (LockTimeoutException) {
            // Another request closes it right now
            $game->refresh();
        }
    }

    /**
     * Closes every vote that is due. For the commands.
     */
    public function closeDueVotes(): void
    {
        Game::whereNotNull('vote_candidates')->whereNull('vote_release_at')->get()
            ->each(fn (Game $game) => $this->closeIfDue($game));
    }

    /**
     * Votes for a card (0 to 2) or the random map (3). False when the vote is closed, the player is ready already or
     * not in this match.
     */
    public function vote(Game $game, User $user, int $option): bool
    {
        if (! $this->isOpen($game) || $option < 0 || $option > self::RANDOM)
            return false;
        if ($option < self::RANDOM && ! isset($game->vote_candidates[$option]))
            return false;

        return DB::table('game_user')
            ->where('game_id', $game->id)->where('user_id', $user->id)->where('map_vote_ready', false)
            ->update(['map_vote' => $option]) > 0;
    }

    /**
     * The player is done voting. With everyone ready the vote closes at once.
     */
    public function ready(Game $game, User $user): bool
    {
        if (! $this->isOpen($game))
            return false;

        $done = DB::table('game_user')
            ->where('game_id', $game->id)->where('user_id', $user->id)
            ->update(['map_vote_ready' => true]) > 0;

        $this->closeIfDue($game);

        return $done;
    }

    public function isOpen(Game $game): bool
    {
        return $game->vote_candidates !== null && $game->vote_result === null && now()->lt($game->vote_ends_at);
    }

    /**
     * The Hunter left during the vote: there is no match without the host. The other players go back to the queue by
     * themselves (the queue adds everyone who is in no match).
     */
    public function hostLeft(User $user): void
    {
        Game::where('creator_user_id', $user->id)
            ->where('status', MatchStatus::Created->value)
            ->whereNotNull('vote_candidates')
            ->get()
            ->filter(fn (Game $game) => $this->holdsMatch($game))
            ->each(fn (Game $game) => $game->delete());
    }

    /**
     * "Leave match" on the vote screen. The game has no way to stop its own search from there, so the backend does both halves:
     * the player is taken out of the match and the queue here (a leaving Hunter ends the match, like when he cancels his search),
     * and the game's next queue request is refused once (see tookLeave), which makes the game drop its search.
     */
    public function leave(User $user): bool
    {
        $game = $user->activeGames()->whereNotNull('vote_candidates')->first();
        if ($game === null || ! $this->holdsMatch($game))
            return false;

        $lock = Cache::lock(self::QUEUE_LOCK, 10);
        try {
            $lock->block(20, function () use ($user) {
                $this->hostLeft($user);
                QueuedPlayer::where('user_id', $user->id)->delete();
                DB::table('game_user')->where('user_id', $user->id)->delete();
            });
        } catch (LockTimeoutException $e) {
            Log::channel('matchmaking')->emergency('Map vote leave: could not acquire the queue lock for user '.$user->id);

            return false;
        } finally {
            $lock->release();
        }

        Cache::put(self::LEFT_KEY.$user->id, true, self::LEFT_SECONDS);

        return true;
    }

    /**
     * True once after the player left from the vote screen: the queue request that asks is the one to refuse.
     */
    public function tookLeave(User $user): bool
    {
        return (bool) Cache::pull(self::LEFT_KEY.$user->id);
    }

    /**
     * The match of the player that has a vote the game still shows, or null.
     */
    public function gameFor(User $user): ?Game
    {
        /** @var ?Game $game */
        $game = $user->activeGames()->whereNotNull('vote_candidates')->first();
        if ($game === null)
            return null;

        $this->closeIfDue($game);

        if ($game->vote_release_at !== null && now()->gt($game->vote_release_at->copy()->addSeconds(self::RESULT_VISIBLE_SECONDS)))
            return null;

        return $game;
    }

    /**
     * Everything the vote screen shows, for one player.
     *
     * @return array{open: bool, matchId: string, leftMs: int, durationMs: int, sinceMs: int, releaseInMs: int, players: int,
     *     voted: int, ready: int, myVote: int, myReady: bool, mySide: string, hunterWeight: float,
     *     cards: array<int, array{key: string, biome: string, name: string, tag: string, bonusAmount: int, bonusCurrency: string, votes: int}>,
     *     randomVotes: int, pips: array<int, array{option: int, side: string, me: bool}>,
     *     result: ?array{option: int, random: bool, key: string, biome: string, name: string, tag: string, bonusAmount: int, bonusCurrency: string},
     *     others: array<int, array{key: string, biome: string, name: string}>}
     */
    public function state(Game $game, User $user): array
    {
        $entries = MatchConfigurationMap::with('map')->whereIn('id', $game->vote_candidates)->get()->keyBy('id');
        $rows = DB::table('game_user')->where('game_id', $game->id)->orderBy('id')->get(['user_id', 'side', 'map_vote', 'map_vote_ready']);
        $mine = $rows->firstWhere('user_id', $user->id);
        $votes = $rows->whereNotNull('map_vote');
        $result = $game->vote_result;
        $now = now();

        $cards = [];
        foreach ($game->vote_candidates as $option => $entryId) {
            $cards[$option] = $this->describe($entries->get($entryId)?->map) + ['votes' => $votes->where('map_vote', $option)->count()];
        }

        $drawn = null;
        $others = [];
        if ($result !== null) {
            $map = ArenaMap::find($result['mapId'] ?? 0);
            $drawn = ['option' => (int) $result['option'], 'random' => (int) $result['option'] === self::RANDOM] + $this->describe($map);

            // The random map: the game flips through other maps before it stops on the drawn one
            if ($drawn['random'] && $game->matchConfiguration !== null) {
                $others = $this->pool($game->matchConfiguration)
                    ->reject(fn (MatchConfigurationMap $entry) => $entry->arena_map_id === $map?->id || in_array($entry->id, $game->vote_candidates, true))
                    ->unique(fn (MatchConfigurationMap $entry) => $entry->map->map_group)
                    ->take(8)
                    ->map(fn (MatchConfigurationMap $entry) => array_intersect_key($this->describe($entry->map), ['key' => 1, 'biome' => 1, 'name' => 1]))
                    ->values()->all();
            }
        }

        $duration = max(5, MatchmakingSettings::get()->mapVoteDuration);

        return [
            'open' => $result === null,
            'matchId' => $game->id,
            'leftMs' => $result === null ? max(0, (int) round($now->diffInMilliseconds($game->vote_ends_at, false))) : 0,
            'durationMs' => $duration * 1000,
            'sinceMs' => $result === null ? 0 : max(0, (int) round(Carbon::createFromTimestampMs($result['closedAtMs'])->diffInMilliseconds($now, false))),
            'releaseInMs' => $game->vote_release_at === null ? 0 : max(0, (int) round($now->diffInMilliseconds($game->vote_release_at, false))),
            'players' => $rows->count(),
            'voted' => $votes->count(),
            'ready' => $rows->where('map_vote_ready', true)->count(),
            'myVote' => $mine?->map_vote === null ? -1 : (int) $mine->map_vote,
            'myReady' => (bool) ($mine?->map_vote_ready ?? false),
            'mySide' => $mine?->side ?? MatchmakingSide::Runner->value,
            'hunterWeight' => $this->hunterWeight(),
            'cards' => $cards,
            'randomVotes' => $votes->where('map_vote', self::RANDOM)->count(),
            'pips' => $votes->map(fn ($row) => ['option' => (int) $row->map_vote, 'side' => $row->side, 'me' => $row->user_id === $user->id])->values()->all(),
            'result' => $drawn,
            'others' => $others,
        ];
    }

    /**
     * The currency a player gets on top for a match on a tagged map: [Iron, Blood Cells, Ink Cells].
     * Nothing without a map vote, and nothing for a player who quit the match.
     *
     * @return array{0: int, 1: int, 2: int}
     */
    public function bonus(Game $game, bool $hasQuit): array
    {
        $bonus = [0, 0, 0];
        $map = $hasQuit || $game->arena_map_id === null ? null : $game->arenaMap;

        if ($map !== null && $map->hasBonus())
            $bonus[array_search($map->bonus_currency, array_keys(ArenaMap::CURRENCIES), true)] = $map->bonus_amount;

        return $bonus;
    }

    /**
     * Chance of every option (0 to 2: cards, 3: random map) for the given votes. Every vote is one ticket, the Hunter's
     * counts as $hunterWeight tickets. Without a vote the random map is certain.
     *
     * @param iterable<array{0: int, 1: bool}> $votes option and whether the Hunter voted it
     * @return array<int, float>
     */
    public static function chances(iterable $votes, float $hunterWeight): array
    {
        $tickets = array_fill(0, self::RANDOM + 1, 0.0);
        foreach ($votes as [$option, $isHunter]) {
            $tickets[$option] += $isHunter ? max(1.0, $hunterWeight) : 1.0;
        }

        $sum = array_sum($tickets);
        if ($sum <= 0) {
            $tickets[self::RANDOM] = 1.0;

            return $tickets;
        }

        return array_map(fn (float $count) => $count / $sum, $tickets);
    }

    /**
     * The maps of a configuration that can be voted on.
     *
     * @return Collection<int, MatchConfigurationMap>
     */
    public function pool(MatchConfiguration $configuration): Collection
    {
        return $configuration->maps()->with('map')->where('weight', '>', 0)->orderBy('id')->get()
            ->filter(fn (MatchConfigurationMap $entry) => $entry->map !== null)->values();
    }

    /**
     * Whether a configuration has enough different maps for a vote.
     */
    public function canVote(MatchConfiguration $configuration): bool
    {
        return $this->pool($configuration)->unique(fn (MatchConfigurationMap $entry) => $entry->map->map_group)->count() >= self::CARDS;
    }

    /**
     * Three different maps for the cards, drawn by weight. Weather variants of one map are never offered together.
     *
     * @param Collection<int, MatchConfigurationMap> $pool
     * @return ?Collection<int, MatchConfigurationMap>
     */
    protected function drawCandidates(Collection $pool): ?Collection
    {
        $candidates = collect();
        $left = $pool;

        while ($candidates->count() < self::CARDS && $left->isNotEmpty()) {
            $entry = $this->drawByWeight($left, fn (MatchConfigurationMap $entry) => $entry->weight);
            $candidates->push($entry);
            $left = $left->reject(fn (MatchConfigurationMap $other) => $other->map->map_group === $entry->map->map_group)->values();
        }

        return $candidates->count() === self::CARDS ? $candidates : null;
    }

    protected function close(Game $game): void
    {
        $rows = DB::table('game_user')->where('game_id', $game->id)->whereNotNull('map_vote')->get(['side', 'map_vote']);
        $chances = self::chances(
            $rows->map(fn ($row) => [(int) $row->map_vote, $row->side === MatchmakingSide::Hunter->value]),
            $this->hunterWeight(),
        );
        $option = $this->drawByWeight(collect(array_keys($chances)), fn (int $option) => $chances[$option]);

        $entries = MatchConfigurationMap::with('map')->whereIn('id', $game->vote_candidates)->get()->keyBy('id');
        $entry = $option === self::RANDOM ? null : $entries->get($game->vote_candidates[$option] ?? 0);

        if ($entry === null && $game->matchConfiguration !== null) {
            // The random map: one that is not on a card. With no other map left, one of the cards.
            $pool = $this->pool($game->matchConfiguration);
            $shown = $entries->map(fn (MatchConfigurationMap $shown) => $shown->map?->map_group)->all();
            $other = $pool->reject(fn (MatchConfigurationMap $candidate) => in_array($candidate->map->map_group, $shown, true))->values();
            $from = $other->isNotEmpty() ? $other : $pool;
            $entry = $from->isEmpty() ? null : $this->drawByWeight($from, fn (MatchConfigurationMap $candidate) => $candidate->weight);
            $option = self::RANDOM;
        }

        // Without a map left (the maps were removed during the vote) the match starts with the configuration's own asset
        $game->vote_result = ['option' => $option, 'entryId' => $entry?->id, 'mapId' => $entry?->arena_map_id, 'closedAtMs' => now()->getTimestampMs()];
        $game->vote_release_at = now()->addSeconds(max(0, MatchmakingSettings::get()->mapVoteResultTime));
        $game->arena_map_id = $entry?->arena_map_id;
        $game->match_asset_path = $entry?->asset_path;
        $game->save();

        Log::channel('matchmaking')->info('Map vote closed', [
            'game' => $game->id, 'votes' => $rows->count(), 'option' => $option, 'map' => $entry?->map?->key, 'asset' => $entry?->asset_path,
        ]);
    }

    protected function everyoneReady(Game $game): bool
    {
        $rows = DB::table('game_user')->where('game_id', $game->id)->pluck('map_vote_ready');

        return $rows->isNotEmpty() && $rows->every(fn ($ready) => (bool) $ready);
    }

    protected function hunterWeight(): float
    {
        return max(1.0, (float) MatchmakingSettings::get()->mapVoteHunterWeight);
    }

    /**
     * @template T
     * @param Collection<int, T> $items
     * @param callable(T): (int|float) $weight
     * @return T
     */
    protected function drawByWeight(Collection $items, callable $weight): mixed
    {
        $weights = $items->map(fn ($item) => max(0.0, (float) $weight($item)))->values();
        $items = $items->values();
        $roll = $this->roll() * $weights->sum();

        foreach ($items as $index => $item) {
            if ($weights[$index] <= 0)
                continue;
            $roll -= $weights[$index];
            if ($roll < 0)
                return $item;
        }

        // Rounding at the very end of the range, or no weight at all
        return $items->last(fn ($item, $index) => $weights[$index] > 0) ?? $items->last();
    }

    /**
     * A random number from 0 up to, but not including, 1.
     */
    protected function roll(): float
    {
        return random_int(0, (1 << 53) - 1) / (1 << 53);
    }

    /**
     * @return array{key: string, biome: string, name: string, tag: string, bonusAmount: int, bonusCurrency: string}
     */
    private function describe(?ArenaMap $map): array
    {
        $bonus = $map?->hasBonus() ?? false;

        return [
            'key' => $map?->key ?? '',
            'biome' => $map?->biome ?? '',
            'name' => $map?->name ?? '',
            'tag' => $bonus ? $map->tag->value : '',
            'bonusAmount' => $bonus ? $map->bonus_amount : 0,
            'bonusCurrency' => $bonus ? $map->bonus_currency : '',
        ];
    }
}
