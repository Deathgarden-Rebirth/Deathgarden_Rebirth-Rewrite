<?php

use App\Classes\Matchmaking\MapVotePools;
use App\Console\Commands\MatchmakingCleanup;
use App\Enums\Game\Matchmaking\MapTag;
use App\Enums\Game\Matchmaking\MatchmakingSide;
use App\Enums\Game\Matchmaking\MatchStatus;
use App\Http\Controllers\Web\Admin\Tools\MatchConfigurationController;
use App\Http\Requests\Api\Admin\Tools\SaveArenaMapsRequest;
use App\Http\Requests\Api\Admin\Tools\SaveMapVoteRequest;
use App\Models\Admin\MatchmakingSettings;
use App\Models\Admin\Versioning\CurrentGameVersion;
use App\Models\Game\Matchmaking\ArenaMap;
use App\Models\Game\Matchmaking\Game;
use App\Models\Game\Matchmaking\MatchConfiguration;
use App\Models\Game\Matchmaking\MatchConfigurationMap;
use App\Models\Game\Matchmaking\QueuedPlayer;
use App\Models\User\User;
use App\Services\Matchmaking\MapVoteService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

const VOTE_CONFIG = '/Game/Configuration/MatchConfig/MatchConfig_Rebirth_1v6.MatchConfig_Rebirth_1v6';

beforeEach(function () {
    Storage::fake('local');
    (new ReflectionProperty(\App\Models\AbstractFileBasedModel::class, 'disk'))->setValue(null, null);
    Cache::flush();

    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.url' => null]);
    DB::purge('sqlite');

    foreach ([
        '2014_10_12_000000_create_users_table',
        '2024_02_14_215520_add_source_to_user',
        '2024_02_16_223813_add_last_known_name_to_users',
        '2024_03_02_115041_create_match_configurations_table',
        '2024_03_02_133901_create_queued_players_table',
        '2024_03_02_142500_create_games_table',
        '2024_03_02_162757_create_game_user_table',
        '2026_12_24_160000_add_seasonal_event_to_match_configurations',
        '2026_12_25_150000_create_map_vote_tables',
    ] as $migration)
        (require database_path("migrations/$migration.php"))->up();

    // The seasonal migration adds its own configurations; these tests bring theirs
    DB::table('match_configurations')->delete();
    (new CurrentGameVersion('test'))->save();
    $this->travelTo(now()->startOfMinute());
});

function voteSettings(bool $enabled = true, int $duration = 20, float $hunterWeight = 1.5, int $resultTime = 8): void
{
    $settings = MatchmakingSettings::get();
    $settings->mapVoteEnabled = $enabled;
    $settings->mapVoteDuration = $duration;
    $settings->mapVoteHunterWeight = $hunterWeight;
    $settings->mapVoteResultTime = $resultTime;
    $settings->save();
}

/** A 1v6 configuration that can be played on the given maps (keys of the arena_maps the migration adds) */
function voteConfiguration(array $maps = ['fire-in-the-sky', 'barren-city', 'gold-rush', 'salt-creek', 'blowout'], int $runners = 6): MatchConfiguration
{
    $configuration = MatchConfiguration::create(['name' => "Rebirth 1v$runners", 'asset_path' => VOTE_CONFIG, 'hunters' => 1, 'runners' => $runners, 'weight' => 100, 'enabled' => true]);

    foreach ($maps as $key) {
        $map = ArenaMap::firstWhere('key', $key);
        MatchConfigurationMap::create([
            'match_configuration_id' => $configuration->id, 'arena_map_id' => $map->id, 'weight' => 1,
            'asset_path' => "/Game/Configuration/MatchConfig/Vote/MatchConfig_Rebirth_1v{$runners}_{$map->biome}.MatchConfig_Rebirth_1v{$runners}_{$map->biome}",
        ]);
    }

    return $configuration;
}

function votePlayer(string $name): User
{
    $user = new User();
    $user->id = Str::uuid()->toString();
    $user->steam_id = random_int(1, PHP_INT_MAX);
    $user->last_known_username = $name;
    $user->saveQuietly();

    return $user;
}

/**
 * Queues one Hunter and the Scavengers and lets the matchmaking make their match.
 *
 * @return array{0: Game, 1: User, 2: User[]} match, Hunter, Scavengers
 */
function voteLobby(int $runners = 6): array
{
    $hunter = votePlayer('Hunter');
    QueuedPlayer::create(['user_id' => $hunter->id, 'side' => MatchmakingSide::Hunter]);
    $scavengers = [];
    for ($i = 1; $i <= $runners; $i++) {
        $scavengers[] = $scavenger = votePlayer("Scavenger $i");
        QueuedPlayer::create(['user_id' => $scavenger->id, 'side' => MatchmakingSide::Runner]);
    }

    test()->artisan('matchmaking:process')->assertSuccessful();

    return [Game::sole(), $hunter, $scavengers];
}

function queueAs(User $user, MatchmakingSide $side = MatchmakingSide::Runner): array
{
    return test()->actingAs(User::find($user->id))->withoutMiddleware()
        ->postJson('/api/v1/queue', ['category' => 'test', 'side' => $side->value, 'additionalUserIds' => [], 'checkOnly' => true, 'region' => 'EU'])
        ->assertOk()->json();
}

function voteAs(User $user, array $query = []): string
{
    $call = test()->actingAs(User::find($user->id))->withoutMiddleware();
    $response = $query === []
        ? $call->get('/api/v1/extensions/map-vote?format=lines')
        : $call->post('/api/v1/extensions/map-vote/vote?'.http_build_query(['format' => 'lines'] + $query));

    return $response->assertOk()->getContent();
}

/** The fields of the first line of that kind */
function voteLine(string $lines, string $kind, int $number = 0): ?array
{
    $found = array_values(array_filter(explode("\n", $lines), fn ($line) => str_starts_with($line, "$kind|")));

    return isset($found[$number]) ? explode('|', $found[$number]) : null;
}

test('the map vote is off by default and a match starts the normal way', function () {
    voteConfiguration();
    [$game, $hunter, $scavengers] = voteLobby();

    expect(MatchmakingSettings::get()->mapVoteEnabled)->toBeFalse()
        ->and($game->vote_candidates)->toBeNull();

    $answer = queueAs($hunter, MatchmakingSide::Hunter);
    expect($answer['status'])->toBe('Matched')
        ->and($answer['matchData']['status'])->toBe('Created')
        ->and($answer['matchData']['creator'])->toBe($hunter->id)
        ->and($answer['matchData']['props']['matchConfiguration'])->toBe(VOTE_CONFIG)
        ->and($answer['matchData']['props']['gameMode'])->toBe(md5(VOTE_CONFIG).'-Default');
    expect(queueAs($scavengers[0])['status'])->toBe('Matched');
    expect(voteAs($hunter))->toContain("vote|none\n");
});

test('with the vote on, every player of a found match gets the vote instead of the match', function () {
    voteSettings();
    voteConfiguration();
    [$game, $hunter, $scavengers] = voteLobby();

    expect($game->vote_candidates)->toHaveCount(3)
        ->and($game->vote_ends_at->getTimestamp())->toBe(now()->addSeconds(20)->getTimestamp())
        ->and($game->status)->toBe(MatchStatus::Created);

    // Nobody is sent to the match yet, not even the Hunter who would open the lobby
    foreach ([[$hunter, MatchmakingSide::Hunter], [$scavengers[0], MatchmakingSide::Runner], [$scavengers[5], MatchmakingSide::Runner]] as [$player, $side]) {
        $answer = queueAs($player, $side);
        expect($answer['status'])->toBe('Queued')->and($answer)->not->toHaveKey('matchData');
    }
    // and nobody was put back into the queue
    expect(QueuedPlayer::count())->toBe(0)->and($game->players()->count())->toBe(7);

    $lines = voteAs($hunter);
    expect(voteLine($lines, 'v'))->toBe(['v', '1', (string) now()->getTimestamp()])
        ->and(voteLine($lines, 'vote'))->toBe(['vote', 'open', $game->id, '20000', '20000', '7', '0', '0', '-1', '0', 'A', '1.5']);
    expect(voteLine(voteAs($scavengers[0]), 'vote')[10])->toBe('B');

    // Three cards with different maps of the configuration, then the random map
    $keys = [];
    foreach ([0, 1, 2] as $option) {
        $card = voteLine($lines, 'map', $option);
        $entry = MatchConfigurationMap::with('map')->find($game->vote_candidates[$option]);
        expect($card)->toBe(['map', (string) $option, $entry->map->key, $entry->map->biome, '0', '', '0', '', $entry->map->name]);
        $keys[] = $entry->map->key;
    }
    expect(array_unique($keys))->toHaveCount(3)
        ->and(voteLine($lines, 'map', 3))->toBe(['map', '3', 'random', '', '0', '', '0', '', ''])
        ->and(voteLine($lines, 'result'))->toBeNull();
});

test('weather variants of one map are never on two cards', function () {
    voteSettings();
    // Three variants of Forest Citadel and two other maps: every vote has the two others and one variant
    $configuration = voteConfiguration(['forest-citadel-autumn', 'forest-citadel-sandstorm', 'forest-citadel-snowstorm', 'barren-city', 'gold-rush']);

    for ($i = 0; $i < 25; $i++) {
        $game = new Game(['status' => MatchStatus::Created]);
        $game->matchConfiguration()->associate($configuration);
        $game->save();
        expect(app(MapVoteService::class)->start($game))->toBeTrue();

        $groups = MatchConfigurationMap::with('map')->whereIn('id', $game->vote_candidates)->get()->map(fn ($entry) => $entry->map->map_group)->sort()->values()->all();
        expect($groups)->toBe(['barren-city', 'forest-citadel', 'gold-rush']);
    }
});

test('a configuration with too few maps starts without a vote', function () {
    voteSettings();
    voteConfiguration(['fire-in-the-sky', 'forest-citadel-autumn', 'forest-citadel-snowstorm']);
    [$game, $hunter] = voteLobby();

    expect($game->vote_candidates)->toBeNull()
        ->and(queueAs($hunter, MatchmakingSide::Hunter)['status'])->toBe('Matched');
});

test('a map with weight 0 is not offered', function () {
    voteSettings();
    $configuration = voteConfiguration();
    $out = ArenaMap::firstWhere('key', 'blowout');
    MatchConfigurationMap::where('arena_map_id', $out->id)->update(['weight' => 0]);
    $service = app(MapVoteService::class);

    expect($service->pool($configuration)->pluck('arena_map_id'))->not->toContain($out->id)
        ->and($service->canVote($configuration))->toBeTrue();
    MatchConfigurationMap::where('arena_map_id', '!=', $out->id)->limit(2)->update(['weight' => 0]);
    expect($service->canVote($configuration->fresh()))->toBeFalse();
});

test('players vote, change their vote and ready up', function () {
    voteSettings();
    voteConfiguration();
    [$game, $hunter, $scavengers] = voteLobby();

    $lines = voteAs($scavengers[0], ['choice' => 1]);
    expect(voteLine($lines, 'vote'))->toBe(['vote', 'open', $game->id, '20000', '20000', '7', '1', '0', '1', '0', 'B', '1.5'])
        ->and(voteLine($lines, 'map', 1)[4])->toBe('1')
        ->and(voteLine($lines, 'pip'))->toBe(['pip', '1', 'B', '1']);

    // A changed vote moves
    $lines = voteAs($scavengers[0], ['choice' => 3]);
    expect(voteLine($lines, 'map', 1)[4])->toBe('0')->and(voteLine($lines, 'map', 3)[4])->toBe('1')->and(voteLine($lines, 'vote')[8])->toBe('3');

    // The Hunter's vote shows as the Hunter's to everyone, and as "me" only to the Hunter
    voteAs($hunter, ['choice' => 0]);
    $lines = voteAs($scavengers[1]);
    expect(voteLine($lines, 'vote')[6])->toBe('2')
        ->and(voteLine($lines, 'pip', 0))->toBe(['pip', '0', 'A', '0'])
        ->and(voteLine($lines, 'pip', 1))->toBe(['pip', '3', 'B', '0'])
        ->and(voteLine(voteAs($hunter), 'pip', 0))->toBe(['pip', '0', 'A', '1']);

    // Options that do not exist are not counted
    foreach ([4, -1, 'x', 1.5] as $wrong)
        expect(voteLine(voteAs($scavengers[2], ['choice' => $wrong]), 'vote')[8])->toBe('-1');

    // Ready: the vote is fixed, with or without having voted
    $lines = voteAs($scavengers[0], ['ready' => 1]);
    expect(voteLine($lines, 'vote')[7])->toBe('1')->and(voteLine($lines, 'vote')[9])->toBe('1');
    expect(voteLine(voteAs($scavengers[0], ['choice' => 2]), 'vote')[8])->toBe('3');
    expect(voteLine(voteAs($scavengers[2], ['ready' => 1]), 'vote'))->toBe(['vote', 'open', $game->id, '20000', '20000', '7', '2', '2', '-1', '1', 'B', '1.5']);

    // Vote and ready in one call
    $lines = voteAs($scavengers[3], ['choice' => 2, 'ready' => 1]);
    expect(voteLine($lines, 'vote')[8])->toBe('2')->and(voteLine($lines, 'vote')[9])->toBe('1')->and(voteLine($lines, 'vote')[6])->toBe('3');
});

test('when the time is up the map is drawn, shown, and then the Hunter opens the lobby on it', function () {
    voteSettings();
    voteConfiguration();
    [$game, $hunter, $scavengers] = voteLobby();

    // Everyone who votes wants card 2
    foreach ([$hunter, $scavengers[0], $scavengers[1]] as $player)
        voteAs($player, ['choice' => 2]);

    $this->travel(19)->seconds();
    expect(voteLine(voteAs($hunter), 'vote'))->toBe(['vote', 'open', $game->id, '1000', '20000', '7', '3', '0', '2', '0', 'A', '1.5']);

    $this->travel(1)->seconds();
    // The queue of any player closes the vote; the match is still held back while the result shows
    expect(queueAs($scavengers[4])['status'])->toBe('Queued');

    $game->refresh();
    $entry = MatchConfigurationMap::with('map')->find($game->vote_candidates[2]);
    expect($game->vote_result['option'])->toBe(2)
        ->and($game->arena_map_id)->toBe($entry->arena_map_id)
        ->and($game->match_asset_path)->toBe($entry->asset_path)
        ->and($game->vote_release_at->getTimestamp())->toBe(now()->addSeconds(8)->getTimestamp());

    $lines = voteAs($scavengers[0]);
    expect(voteLine($lines, 'vote'))->toBe(['vote', 'closed', $game->id, '0', '8000', '7', '3', '0', '2', '0', 'B', '1.5'])
        ->and(voteLine($lines, 'result'))->toBe(['result', '2', '0', $entry->map->key, $entry->map->biome, '', '0', '', $entry->map->name])
        ->and(voteLine($lines, 'other'))->toBeNull();

    // Votes after the end change nothing
    voteAs($scavengers[5], ['choice' => 0]);
    expect(DB::table('game_user')->where('user_id', $scavengers[5]->id)->value('map_vote'))->toBeNull();

    $this->travel(7)->seconds();
    expect(queueAs($hunter, MatchmakingSide::Hunter)['status'])->toBe('Queued')
        ->and(voteLine(voteAs($hunter), 'vote')[3])->toBe('7000');

    $this->travel(1)->seconds();
    $answer = queueAs($hunter, MatchmakingSide::Hunter);
    expect($answer['status'])->toBe('Matched')
        ->and($answer['matchData']['status'])->toBe('Created')
        ->and($answer['matchData']['creator'])->toBe($hunter->id)
        ->and($answer['matchData']['players'])->toHaveCount(7)
        ->and($answer['matchData']['props']['matchConfiguration'])->toBe($entry->asset_path)
        ->and($answer['matchData']['props']['gameMode'])->toBe(md5($entry->asset_path).'-Default')
        ->and($answer['matchData']['props']['countB'])->toBe(6);
    expect(queueAs($scavengers[0])['matchData']['props']['matchConfiguration'])->toBe($entry->asset_path);

    // The game still gets the result while it loads, then the vote is gone
    expect(voteLine(voteAs($scavengers[0]), 'vote')[1])->toBe('closed');
    $this->travel(MapVoteService::RESULT_VISIBLE_SECONDS + 1)->seconds();
    expect(voteAs($scavengers[0]))->toContain("vote|none\n");
});

test('the vote closes at once when every player is ready', function () {
    voteSettings();
    voteConfiguration();
    [$game, $hunter, $scavengers] = voteLobby();

    voteAs($hunter, ['choice' => 0, 'ready' => 1]);
    foreach (array_slice($scavengers, 0, 5) as $scavenger)
        voteAs($scavenger, ['choice' => 0, 'ready' => 1]);
    expect($game->fresh()->vote_result)->toBeNull();

    $lines = voteAs($scavengers[5], ['choice' => 0, 'ready' => 1]);
    expect(voteLine($lines, 'vote')[1])->toBe('closed')
        ->and(voteLine($lines, 'result')[1])->toBe('0')
        ->and($game->fresh()->vote_release_at->getTimestamp())->toBe(now()->addSeconds(8)->getTimestamp());
});

test('without any vote the random map wins, and it is none of the cards', function () {
    voteSettings();
    voteConfiguration();
    [$game, $hunter] = voteLobby();

    $this->travel(20)->seconds();
    $lines = voteAs($hunter);
    $game->refresh();

    $shown = MatchConfigurationMap::whereIn('id', $game->vote_candidates)->pluck('arena_map_id')->all();
    expect($game->vote_result['option'])->toBe(MapVoteService::RANDOM)
        ->and($shown)->not->toContain($game->arena_map_id)
        ->and($game->match_asset_path)->toBe(MatchConfigurationMap::firstWhere('arena_map_id', $game->arena_map_id)->asset_path);

    $map = ArenaMap::find($game->arena_map_id);
    expect(voteLine($lines, 'result'))->toBe(['result', '3', '1', $map->key, $map->biome, '', '0', '', $map->name]);
    // The one map that is neither on a card nor drawn, for the game to flip through
    $other = ArenaMap::whereNotIn('id', [...$shown, $map->id])->whereIn('id', MatchConfigurationMap::pluck('arena_map_id'))->sole();
    expect(voteLine($lines, 'other'))->toBe(['other', $other->key, $other->biome, $other->name])
        ->and(voteLine($lines, 'other', 1))->toBeNull();
});

test('the random map falls back to the cards when the configuration has no other map', function () {
    voteSettings();
    voteConfiguration(['fire-in-the-sky', 'barren-city', 'gold-rush']);
    [$game, $hunter] = voteLobby();

    $this->travel(20)->seconds();
    voteAs($hunter);
    $game->refresh();

    expect($game->vote_result['option'])->toBe(MapVoteService::RANDOM)
        ->and(MatchConfigurationMap::whereIn('id', $game->vote_candidates)->pluck('arena_map_id'))->toContain($game->arena_map_id);
});

test('every vote is a ticket and the vote of the Hunter counts more', function () {
    // Hunter on card 0, two Scavengers on card 1, one on the random map
    $chances = MapVoteService::chances([[0, true], [1, false], [1, false], [3, false]], 1.5);
    expect($chances)->toEqualWithDelta([1.5 / 4.5, 2 / 4.5, 0, 1 / 4.5], 1e-9);

    // The same weight as a Scavenger
    expect(MapVoteService::chances([[0, true], [1, false]], 1))->toEqualWithDelta([0.5, 0.5, 0, 0], 1e-9);
    // Never less than a Scavenger
    expect(MapVoteService::chances([[0, true], [1, false]], 0.2))->toEqualWithDelta([0.5, 0.5, 0, 0], 1e-9);
    // Nobody voted
    expect(MapVoteService::chances([], 1.5))->toBe([0.0, 0.0, 0.0, 1.0]);
});

test('the draw follows the chances', function () {
    voteSettings(hunterWeight: 3);
    $configuration = voteConfiguration();
    $service = new class extends MapVoteService
    {
        public float $next = 0;

        protected function roll(): float
        {
            return $this->next;
        }
    };

    // Hunter (3 tickets) on card 0, one Scavenger on card 1: card 0 below 0.75, card 1 from there
    foreach ([[0.0, 0], [0.74, 0], [0.76, 1], [0.999, 1]] as [$roll, $expected]) {
        $game = new Game(['status' => MatchStatus::Created]);
        $game->matchConfiguration()->associate($configuration);
        $game->save();
        $hunter = votePlayer('Hunter');
        $scavenger = votePlayer('Scavenger');
        $game->players()->attach($hunter, ['side' => MatchmakingSide::Hunter->value]);
        $game->players()->attach($scavenger, ['side' => MatchmakingSide::Runner->value]);

        $service->next = 0;
        $service->start($game);
        $service->vote($game, $hunter, 0);
        $service->vote($game, $scavenger, 1);
        $this->travel(20)->seconds();
        $service->next = $roll;
        $service->closeIfDue($game);

        expect($game->fresh()->vote_result['option'])->toBe($expected);
    }
});

test('a player whose game crashed during the vote does not stop the match and stays in it', function () {
    voteSettings();
    voteConfiguration();
    [$game, $hunter, $scavengers] = voteLobby();
    $crashed = $scavengers[5];

    // Everyone but the crashed player keeps asking the queue and votes
    $alive = fn () => collect([$hunter, ...array_slice($scavengers, 0, 5)])
        ->each(fn (User $player) => queueAs($player, $player->id === $hunter->id ? MatchmakingSide::Hunter : MatchmakingSide::Runner));
    foreach (array_slice($scavengers, 0, 5) as $scavenger)
        voteAs($scavenger, ['choice' => 1, 'ready' => 1]);
    voteAs($hunter, ['choice' => 1, 'ready' => 1]);

    // Not everyone is ready, so the vote runs its full time
    expect($game->fresh()->vote_result)->toBeNull();
    $this->travel(10)->seconds();
    $alive();
    $this->travel(10)->seconds();
    $alive();
    expect($game->fresh()->vote_result['option'])->toBe(1);

    $this->travel(8)->seconds();
    $answer = queueAs($hunter, MatchmakingSide::Hunter);
    expect($answer['status'])->toBe('Matched')
        // the match starts with the crashed player in it
        ->and($answer['matchData']['players'])->toHaveCount(7)->toContain($crashed->id)
        ->and($answer['matchData']['sideB'])->toContain($crashed->id);
    expect(queueAs($scavengers[0])['status'])->toBe('Matched');
});

test('the cleanup leaves a match alone while it votes, and nobody has to ask for the vote to close', function () {
    voteSettings(duration: 60);
    voteConfiguration();
    [$game] = voteLobby();

    // Older than the 30 seconds after which a match that never opened is deleted
    $this->travel(45)->seconds();
    DB::table('game_user')->update(['updated_at' => now()]);
    $this->artisan('matchmaking:cleanup')->assertSuccessful();
    expect(Game::count())->toBe(1)->and($game->fresh()->vote_result)->toBeNull();

    // The commands close the vote when no player asks
    $this->travel(15)->seconds();
    $this->artisan('matchmaking:process')->assertSuccessful();
    expect($game->fresh()->vote_result)->not->toBeNull();

    // Shown for 8 seconds, then the Hunter has the usual 30 seconds to open the lobby
    $this->travel(8 + MatchmakingCleanup::CREATED_GAME_TIMEOUT)->seconds();
    DB::table('game_user')->update(['updated_at' => now()]);
    $this->artisan('matchmaking:cleanup')->assertSuccessful();
    expect(Game::count())->toBe(1);

    $this->travel(1)->seconds();
    DB::table('game_user')->update(['updated_at' => now()]);
    $this->artisan('matchmaking:cleanup')->assertSuccessful();
    expect(Game::count())->toBe(0);
});

test('during the vote the cleanup keeps a silent Scavenger but not a silent Hunter', function () {
    voteSettings(duration: 60);
    voteConfiguration();
    [$game, $hunter, $scavengers] = voteLobby();

    // One Scavenger stopped asking 31 seconds ago, everyone else is alive
    $this->travel(31)->seconds();
    DB::table('game_user')->where('user_id', '!=', $scavengers[5]->id)->update(['updated_at' => now()]);
    $this->artisan('matchmaking:cleanup')->assertSuccessful();
    expect($game->players()->count())->toBe(7);

    // After the vote and its result the usual rule applies again and the slot is free for the matchmaking to fill
    $this->travel(29)->seconds();
    DB::table('game_user')->where('user_id', '!=', $scavengers[5]->id)->update(['updated_at' => now()]);
    $this->artisan('matchmaking:cleanup')->assertSuccessful();
    expect($game->fresh()->vote_result)->not->toBeNull()->and($game->players()->count())->toBe(7);

    $this->travel(8)->seconds();
    DB::table('game_user')->where('user_id', '!=', $scavengers[5]->id)->update(['updated_at' => now()]);
    $this->artisan('matchmaking:cleanup')->assertSuccessful();
    expect(Game::count())->toBe(1)->and($game->players()->count())->toBe(6);
});

test('a Hunter who is gone during the vote ends the match', function () {
    voteSettings(duration: 60);
    voteConfiguration();
    [$game, $hunter] = voteLobby();

    $this->travel(31)->seconds();
    DB::table('game_user')->where('user_id', '!=', $hunter->id)->update(['updated_at' => now()]);
    $this->artisan('matchmaking:cleanup')->assertSuccessful();
    expect(Game::count())->toBe(0);
});

test('a match without a vote is still deleted 30 seconds after it was made', function () {
    voteConfiguration();
    voteLobby();

    $this->travel(MatchmakingCleanup::CREATED_GAME_TIMEOUT)->seconds();
    DB::table('game_user')->update(['updated_at' => now()]);
    $this->artisan('matchmaking:cleanup')->assertSuccessful();
    expect(Game::count())->toBe(1);

    $this->travel(1)->seconds();
    DB::table('game_user')->update(['updated_at' => now()]);
    $this->artisan('matchmaking:cleanup')->assertSuccessful();
    expect(Game::count())->toBe(0);
});

function leaveQueue(User $user): void
{
    test()->actingAs(User::find($user->id))->withoutMiddleware()
        ->postJson('/metrics/matchmaking/event', [
            'playerId' => $user->id, 'matchId' => null, 'playerRole' => 'Runner', 'faction' => 'Runner', 'endState' => 'Cancelled',
            'group' => 'none', 'region' => 'EU', 'groupSize' => 1, 'beginTime' => 1, 'endTime' => 2, 'eventType' => 'EndOfMatchmaking',
        ])->assertNoContent();
}

test('a Scavenger who leaves during the vote is out and the vote goes on', function () {
    voteSettings();
    voteConfiguration();
    [$game, $hunter, $scavengers] = voteLobby();

    voteAs($scavengers[0], ['choice' => 2]);
    leaveQueue($scavengers[0]);

    $lines = voteAs($hunter);
    expect(voteLine($lines, 'vote'))->toBe(['vote', 'open', $game->id, '20000', '20000', '6', '0', '0', '-1', '0', 'A', '1.5'])
        ->and(voteAs($scavengers[0]))->toContain("vote|none\n");
});

test('when the Hunter leaves during the vote the match is gone and the Scavengers are back in the queue', function () {
    voteSettings();
    voteConfiguration();
    [$game, $hunter, $scavengers] = voteLobby();

    leaveQueue($hunter);

    // In no match anymore: the next queue request of the game puts each of them back into the queue
    expect(Game::count())->toBe(0)
        ->and(voteAs($scavengers[0]))->toContain("vote|none\n")
        ->and(User::find($scavengers[0]->id)->activeGames()->count())->toBe(0);
});

test('leave on the vote screen takes a Scavenger out and refuses his game\'s next queue request once', function () {
    voteSettings();
    voteConfiguration();
    [$game, $hunter, $scavengers] = voteLobby();
    $leaver = $scavengers[0];

    voteAs($leaver, ['choice' => 2]);
    expect(voteAs($leaver, ['leave' => 1]))->toContain("vote|none\n")
        ->and(User::find($leaver->id)->activeGames()->count())->toBe(0)
        ->and(QueuedPlayer::where('user_id', $leaver->id)->count())->toBe(0);

    // the others vote on, without him and without his vote
    expect(voteLine(voteAs($hunter), 'vote'))->toBe(['vote', 'open', $game->id, '20000', '20000', '6', '0', '0', '-1', '0', 'A', '1.5']);

    // the game still searches: its next queue request is refused (that ends its search), and nothing puts him back
    $ask = fn () => test()->actingAs(User::find($leaver->id))->withoutMiddleware()
        ->postJson('/api/v1/queue', ['category' => 'test', 'side' => MatchmakingSide::Runner->value, 'additionalUserIds' => [], 'checkOnly' => true, 'region' => 'EU']);
    $ask()->assertForbidden();
    expect(QueuedPlayer::where('user_id', $leaver->id)->count())->toBe(0);

    // only that one request: a search he starts afterwards is not refused
    expect(app(MapVoteService::class)->tookLeave(User::find($leaver->id)))->toBeFalse();
});

test('leave on the vote screen by the Hunter ends the match', function () {
    voteSettings();
    voteConfiguration();
    [$game, $hunter, $scavengers] = voteLobby();

    expect(voteAs($hunter, ['leave' => 1]))->toContain("vote|none\n")
        ->and(Game::count())->toBe(0)
        ->and(voteAs($scavengers[0]))->toContain("vote|none\n");

    // only the one who left gets his next queue request refused
    expect(app(MapVoteService::class)->tookLeave(User::find($scavengers[0]->id)))->toBeFalse()
        ->and(app(MapVoteService::class)->tookLeave(User::find($hunter->id)))->toBeTrue();
});

test('leave without a vote does nothing', function () {
    voteSettings();
    voteConfiguration();
    $player = votePlayer('Loner');

    expect(voteAs($player, ['leave' => 1]))->toContain("vote|none\n")
        ->and(app(MapVoteService::class)->tookLeave(User::find($player->id)))->toBeFalse();
});

test('without the vote the Hunter leaving keeps the match, like before', function () {
    voteConfiguration();
    [$game, $hunter] = voteLobby();

    leaveQueue($hunter);

    expect(Game::count())->toBe(1);
});

test('switching the vote off lets a running vote finish', function () {
    voteSettings();
    voteConfiguration();
    [$game, $hunter] = voteLobby();
    voteSettings(enabled: false);

    expect(queueAs($hunter, MatchmakingSide::Hunter)['status'])->toBe('Queued');
    $this->travel(20)->seconds();
    expect(queueAs($hunter, MatchmakingSide::Hunter)['status'])->toBe('Queued');
    $this->travel(8)->seconds();
    expect(queueAs($hunter, MatchmakingSide::Hunter)['status'])->toBe('Matched')
        ->and($game->fresh()->match_asset_path)->not->toBeNull();
});

test('a tagged map shows its bonus on the card and pays it to players who finish the match', function () {
    voteSettings();
    voteConfiguration(['fire-in-the-sky', 'barren-city', 'gold-rush']);
    ArenaMap::query()->update(['tag' => MapTag::New->value, 'bonus_currency' => 'CurrencyC', 'bonus_amount' => 250]);
    [$game, $hunter, $scavengers] = voteLobby();

    $lines = voteAs($hunter);
    foreach ([0, 1, 2] as $option)
        expect(array_slice(voteLine($lines, 'map', $option), 5, 3))->toBe(['new', '250', 'CurrencyC']);

    voteAs($hunter, ['choice' => 0]);
    $this->travel(20)->seconds();
    expect(array_slice(voteLine(voteAs($hunter), 'result'), 5, 3))->toBe(['new', '250', 'CurrencyC']);

    $service = app(MapVoteService::class);
    $game->refresh();
    expect($service->bonus($game, false))->toBe([0, 0, 250])
        // nothing for a player who quit
        ->and($service->bonus($game, true))->toBe([0, 0, 0]);

    $game->arenaMap->update(['bonus_currency' => 'CurrencyA', 'bonus_amount' => 500]);
    expect($service->bonus($game->fresh(), false))->toBe([500, 0, 0]);

    // A tag without a bonus, or a bonus without a tag, shows and pays nothing
    $game->arenaMap->update(['tag' => null]);
    expect($service->bonus($game->fresh(), false))->toBe([0, 0, 0]);
});

test('a match without a vote pays no map bonus', function () {
    $configuration = voteConfiguration();
    $game = new Game(['status' => MatchStatus::Created]);
    $game->matchConfiguration()->associate($configuration);
    $game->save();

    expect(app(MapVoteService::class)->bonus($game, false))->toBe([0, 0, 0]);
});

/** Signs an admin in for the Match Configuration page */
function voteAdmin(): void
{
    test()->withoutVite();
    test()->withoutMiddleware(\App\Http\Middleware\AdminPermissionCheck::class);
    $admin = (new class extends User
    {
        public function can($abilities, $arguments = []): bool
        {
            return true;
        }
    })->forceFill(['id' => (string) Str::uuid(), 'last_known_username' => 'Admin']);
    $admin->exists = true;
    test()->actingAs($admin);
}

test('the admin switches the vote on and sets its times', function () {
    voteAdmin();
    $url = route('match-configuration.save.map-vote');

    $this->post($url, ['mapVoteEnabled' => '1', 'mapVoteDuration' => '25', 'mapVoteHunterWeight' => '2', 'mapVoteResultTime' => '6'])
        ->assertSessionHasNoErrors()->assertSessionHas('alert-success');
    $settings = MatchmakingSettings::get();
    expect([$settings->mapVoteEnabled, $settings->mapVoteDuration, $settings->mapVoteHunterWeight, $settings->mapVoteResultTime])->toBe([true, 25, 2.0, 6])
        // the waiting time of the other form is untouched
        ->and($settings->matchWaitingTime)->toBe(10);

    // The unchecked box sends only the hidden 0
    $this->post($url, ['mapVoteEnabled' => '0', 'mapVoteDuration' => '25', 'mapVoteHunterWeight' => '1.5', 'mapVoteResultTime' => '6'])->assertSessionHasNoErrors();
    expect(MatchmakingSettings::get()->mapVoteEnabled)->toBeFalse();

    foreach ([['mapVoteDuration' => 4], ['mapVoteDuration' => 121], ['mapVoteHunterWeight' => 0.5], ['mapVoteHunterWeight' => 6], ['mapVoteResultTime' => 31]] as $wrong) {
        $this->post($url, $wrong + ['mapVoteEnabled' => '1', 'mapVoteDuration' => '20', 'mapVoteHunterWeight' => '1.5', 'mapVoteResultTime' => '8'])
            ->assertSessionHasErrors(array_key_first($wrong));
    }
    expect(MatchmakingSettings::get()->mapVoteEnabled)->toBeFalse();
});

test('the admin sets name, tag, bonus and weights of the maps', function () {
    voteAdmin();
    $url = route('match-configuration.save.maps');
    voteConfiguration(['fire-in-the-sky', 'barren-city', 'gold-rush']);
    [$fire, $barren, $gold] = [ArenaMap::firstWhere('key', 'fire-in-the-sky'), ArenaMap::firstWhere('key', 'barren-city'), ArenaMap::firstWhere('key', 'gold-rush')];
    $entry = MatchConfigurationMap::firstWhere('arena_map_id', $fire->id);

    $this->post($url, [
        'maps' => [
            $fire->id => ['name' => 'Fire in the Sky', 'tag' => 'reworked', 'bonus_currency' => 'CurrencyA', 'bonus_amount' => '250'],
            // No tag: the bonus fields of the form are ignored
            $barren->id => ['name' => 'Barren City 2', 'tag' => '', 'bonus_currency' => 'CurrencyB', 'bonus_amount' => '100'],
        ],
        'weights' => [$entry->id => '3'],
    ])->assertSessionHasNoErrors()->assertSessionHas('alert-success');

    expect($fire->fresh()->only(['tag', 'bonus_currency', 'bonus_amount']))->toBe(['tag' => MapTag::Reworked, 'bonus_currency' => 'CurrencyA', 'bonus_amount' => 250])
        ->and($fire->fresh()->hasBonus())->toBeTrue()
        ->and($barren->fresh()->only(['name', 'tag', 'bonus_currency', 'bonus_amount']))->toBe(['name' => 'Barren City 2', 'tag' => null, 'bonus_currency' => null, 'bonus_amount' => 0])
        ->and($gold->fresh()->name)->toBe('Gold Rush')
        ->and($entry->fresh()->weight)->toBe(3);

    // A tag needs a bonus
    $this->post($url, ['maps' => [$gold->id => ['name' => 'Gold Rush', 'tag' => 'new', 'bonus_currency' => 'CurrencyA', 'bonus_amount' => '0']]])
        ->assertSessionHasErrors("maps.$gold->id.bonus_amount");
    $this->post($url, ['maps' => [$gold->id => ['name' => 'Gold Rush', 'tag' => 'shiny', 'bonus_currency' => 'CurrencyA', 'bonus_amount' => '10']]])
        ->assertSessionHasErrors("maps.$gold->id.tag");
    $this->post($url, ['maps' => [$gold->id => ['name' => 'Gold Rush', 'tag' => 'new', 'bonus_currency' => 'Gold', 'bonus_amount' => '10']]])
        ->assertSessionHasErrors("maps.$gold->id.bonus_currency");
    $this->post($url, ['maps' => [$gold->id => ['name' => 'Gold Rush', 'tag' => '']], 'weights' => [$entry->id => '101']])
        ->assertSessionHasErrors("weights.$entry->id");
    expect($gold->fresh()->tag)->toBeNull();
});

test('the Match Configuration page shows the map vote', function () {
    voteAdmin();
    voteConfiguration();
    voteConfiguration(['fire-in-the-sky', 'barren-city'], 4);
    ArenaMap::where('key', 'salt-creek')->update(['tag' => 'bonus', 'bonus_currency' => 'CurrencyC', 'bonus_amount' => 250]);
    $page = fn () => $this->get(route(MatchConfigurationController::class))->assertOk();

    $page()->assertSee('Map vote')
        ->assertSee('1 of 2 enabled match configurations have enough maps for a vote.')
        ->assertSee('Rebirth 1v6')->assertSee('Too few maps')
        ->assertSee('Biome_WA_Rivers_AutumnDay')
        ->assertSee('name="maps['.ArenaMap::firstWhere('key', 'salt-creek')->id.'][bonus_amount]"', false)
        ->assertDontSee('name="mapVoteEnabled" type="checkbox" value="1" class="admin-check" checked', false);

    voteSettings();
    $page()->assertSee('name="mapVoteEnabled" type="checkbox" value="1" class="admin-check" checked', false);

    // Without maps per configuration no match gets a vote, and the page says so
    MatchConfigurationMap::query()->delete();
    $page()->assertSee('0 of 2 enabled match configurations have enough maps for a vote.')->assertSee('No match configuration has maps yet');
});

test('the migration can be rolled back', function () {
    $migration = require database_path('migrations/2026_12_25_150000_create_map_vote_tables.php');
    $migration->down();

    expect(Schema::hasTable('arena_maps'))->toBeFalse()
        ->and(Schema::hasTable('match_configuration_maps'))->toBeFalse()
        ->and(Schema::hasColumn('games', 'vote_candidates'))->toBeFalse()
        ->and(Schema::hasColumn('game_user', 'map_vote'))->toBeFalse();

    $migration->up();
    expect(ArenaMap::count())->toBe(13);
});

test('match configurations get the maps of the game files', function () {
    $folder = MapVotePools::ASSET_FOLDER;
    $capture = MatchConfiguration::create(['name' => 'Capture 1v6', 'asset_path' => "{$folder}MatchConfig_Rebirth_1v6_CapturePoint.MatchConfig_Rebirth_1v6_CapturePoint", 'hunters' => 1, 'runners' => 6]);
    $lunar = MatchConfiguration::create(['name' => 'Lunar New Year 1v6', 'asset_path' => "{$folder}MatchConfig_Rebirth_1v6_LunarNewYear.MatchConfig_Rebirth_1v6_LunarNewYear", 'hunters' => 1, 'runners' => 6]);

    (require database_path('migrations/2026_12_25_151000_add_map_vote_pools.php'))->up();

    $service = app(MapVoteService::class);
    $pool = $capture->maps()->with('map')->get()->keyBy(fn ($entry) => $entry->map->biome);
    expect($pool->keys()->sort()->values()->all())->toBe(collect(MapVotePools::POOLS['MatchConfig_Rebirth_1v6_CapturePoint'])->keys()->sort()->values()->all())
        ->and($pool['Biome_ARC_BlastFurnace']->weight)->toBe(2)
        ->and($pool['Biome_ARC_BlastFurnace']->asset_path)->toBe("{$folder}MatchConfig_Rebirth_1v6_CapturePoint_Map_ARC_BlastFurnace.MatchConfig_Rebirth_1v6_CapturePoint_Map_ARC_BlastFurnace")
        ->and($pool['Biome_FOR_SandStorm']->weight)->toBe(1)
        ->and($service->canVote($capture))->toBeTrue()
        // the event map has no vote
        ->and($lunar->maps()->count())->toBe(0)
        ->and($service->canVote($lunar))->toBeFalse();

    // Every biome of the list is a map the vote knows
    foreach (MapVotePools::POOLS as $configuration => $biomes) {
        expect(ArenaMap::whereIn('biome', array_keys($biomes))->count())->toBe(count($biomes), $configuration);
        expect(count($biomes))->toBeGreaterThanOrEqual(3);
    }

    // A configuration that comes later gets its maps with the button; weights that were set stay
    $pool['Biome_ARC_BlastFurnace']->update(['weight' => 7]);
    $base = MatchConfiguration::create(['name' => 'Rebirth 1v6', 'asset_path' => VOTE_CONFIG, 'hunters' => 1, 'runners' => 6]);
    voteAdmin();
    $this->post(route('match-configuration.sync.maps'))->assertSessionHas('alert-success', '10 maps were added to the match configurations.');
    expect($base->maps()->count())->toBe(10)
        ->and($capture->maps()->count())->toBe(9)
        ->and($pool['Biome_ARC_BlastFurnace']->fresh()->weight)->toBe(7);
    $this->post(route('match-configuration.sync.maps'))->assertSessionHas('alert-success', 'Every match configuration already has the maps of the game files.');
});
