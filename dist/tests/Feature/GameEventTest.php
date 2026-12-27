<?php

use App\Classes\Config\EventAssets;
use App\Enums\Auth\Permissions;
use App\Enums\Auth\Roles;
use App\Enums\Game\Characters;
use App\Enums\Game\CharacterState;
use App\Enums\Game\ExperienceEventType;
use App\Enums\Game\GameEventStatus;
use App\Enums\Game\GameEventType;
use App\Enums\Game\ItemQuality;
use App\Enums\Game\RewardType;
use App\Enums\Game\SeasonalEvent;
use App\Exceptions\GameEventException;
use App\Http\Controllers\Api\Player\ChallengeController;
use App\Http\Controllers\Web\Admin\Tools\AdminToolController;
use App\Http\Controllers\Web\Admin\Tools\GameEventsController;
use App\Models\Admin\ExperienceMultipliers;
use App\Models\Admin\SeasonalEventSettings;
use App\Models\Game\CatalogItem;
use App\Models\Game\Events\GameEvent;
use App\Models\Game\Events\GameEventPage;
use App\Models\Game\Inbox\InboxMessage;
use App\Models\Game\TimedChallenge;
use App\Models\User\PlayerData;
use App\Models\User\User;
use App\Services\Events\GameEventEditor;
use App\Services\Events\GameEventService;
use App\Services\Events\GameEventValidator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

const EVENT_DELIVER = '/Game/Challenges/Challenge_Deliver_Runner.Challenge_Deliver_Runner';
const EVENT_REVIVE = '/Game/Challenges/Progression/General/Challenge_Revive_Runner.Challenge_Revive_Runner';
const EVENT_EXITS = '/Game/Challenges/Progression/General/Challenge_Exit_Runner.Challenge_Exit_Runner';

beforeEach(function () {
    Storage::fake('local');
    (new ReflectionProperty(\App\Models\AbstractFileBasedModel::class, 'disk'))->setValue(null, null);

    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.url' => null]);
    DB::purge('sqlite');

    foreach ([
        '2014_10_12_000000_create_users_table',
        '2024_02_14_205305_create_permission_tables',
        '2024_02_14_215520_add_source_to_user',
        '2024_02_15_012544_create_player_data_table',
        '2024_02_15_013020_create_character_data_table',
        '2024_02_16_223813_add_last_known_name_to_users',
        '2024_02_17_180538_create_catalog_tables',
        '2024_02_17_190318_create_catalog_meta_gameplay_tags',
        '2024_02_17_191458_create_catalog_bundle_items_table',
        '2024_02_20_223106_add_new_character_data',
        '2024_02_21_234724_add_faction_levels_to_player_data',
        '2024_02_24_152115_add_currency_to_player_data',
        '2024_02_24_154905_add_player_inventory_table',
        '2024_03_01_022841_create_quitter_states_table',
        '2024_03_02_115041_create_match_configurations_table',
        '2024_03_02_142500_create_games_table',
        '2024_05_20_024342_create_inbox_messages_table',
        '2024_07_31_185616_create_archived_player_progressions_table',
        '2024_12_03_201112_create_timed_challenges_table',
        '2024_12_03_203904_create_player_data_timed_chalenge_table',
        '2026_12_24_230000_create_game_events_tables',
    ] as $migration)
        (require database_path("migrations/$migration.php"))->up();

    Role::findOrCreate(Roles::Playtester->value);
    $this->freezeSecond();
});

function eventPlayer(string $name = 'Player', ?Roles $role = null): User
{
    $user = new User();
    $user->id = Str::uuid()->toString();
    $user->steam_id = random_int(1, PHP_INT_MAX);
    $user->last_known_username = $name;
    $user->saveQuietly();

    // Without the default items and characters a real registration adds
    $data = new PlayerData();
    $data->user_id = $user->id;
    $data->saveQuietly();

    if ($role !== null)
        $user->assignRole($role->value);

    return $user;
}

function eventItem(string $name, ItemQuality $quality = ItemQuality::Epic, array $pieces = []): CatalogItem
{
    $item = new CatalogItem();
    $item->forceFill([
        'id' => Str::uuid()->toString(), 'display_name' => $name, 'initial_quantity' => 0, 'consumable' => false, 'purchasable' => true,
        'meta_min_player_level' => 0, 'meta_min_character_level' => 0, 'meta_is_unbreakable_fullset' => false,
        'meta_origin' => 'None', 'meta_quality' => $quality->value, 'meta_group_type' => '', 'meta_has_bundle_items' => $pieces !== [],
    ])->save();
    $item->bundleItems()->sync(array_map(fn ($piece) => $piece->id, $pieces));

    return $item;
}

function eventCurrency(string $currency, int $amount, int $xp = 1000): array
{
    return ['reward_type' => 'currency', 'reward_id' => $currency, 'amount' => $amount, 'required_xp' => $xp];
}

function eventItemTier(CatalogItem $item, int $xp = 1000): array
{
    return ['reward_type' => 'inventory', 'reward_id' => $item->id, 'amount' => 1, 'required_xp' => $xp];
}

/** What the editor page sends */
function eventPayload(GameEvent $event, array $change = []): array
{
    $event = $event->fresh(['pages.tiers', 'challenges']);

    return array_replace([
        'version' => $event->updated_at->getTimestamp(),
        'type' => $event->type->value,
        'name' => $event->name,
        'claim_days' => $event->claim_days,
        'starts_at' => $event->starts_at?->format('Y-m-d\TH:i') ?? now()->subDay()->format('Y-m-d\TH:i'),
        'ends_at' => $event->ends_at?->format('Y-m-d\TH:i') ?? now()->addWeek()->format('Y-m-d\TH:i'),
        'pages' => $event->pages->map(fn ($page) => [
            ...$page->only(['id', 'set_item_id', 'title']),
            'tiers' => $page->tiers->map(fn ($tier) => [...$tier->only(['id', 'reward_id', 'amount', 'required_xp']), 'reward_type' => $tier->reward_type->value])->all(),
        ])->all(),
        'challenges' => $event->challenges->map(fn ($c) => [...$c->only(['id', 'blueprint_path', 'completion_value']), 'faction' => $c->faction->value])->all(),
    ], $change);
}

function eventPass(array $tiers, array $change = [], ?CatalogItem $set = null): GameEvent
{
    $editor = app(GameEventEditor::class);
    $event = $editor->create('Winter Pass', GameEventType::Xp);

    return $editor->save($event, eventPayload($event, [
        'pages' => [['set_item_id' => $set?->id, 'title' => ['en' => 'Page'], 'tiers' => $tiers]], ...$change,
    ]));
}

function challengeEvent(array $challenges, array $tiers): GameEvent
{
    $editor = app(GameEventEditor::class);
    $event = $editor->create('Launch', GameEventType::Challenges);

    return $editor->save($event, eventPayload($event, [
        'pages' => [['title' => ['en' => 'Page'], 'tiers' => $tiers]],
        'challenges' => array_map(fn ($c) => ['blueprint_path' => $c[0], 'faction' => 'Runner', 'completion_value' => $c[1]], $challenges),
    ]));
}

/** The game files as the test wants them */
function eventAssets(array $data): void
{
    $file = tempnam(sys_get_temp_dir(), 'assets');
    file_put_contents($file, json_encode($data));
    EventAssets::use($file);
}

function eventService(): GameEventService
{
    return app(GameEventService::class);
}

function eventReport(User $user, TimedChallenge $challenge, int $progress, bool $complete = false): void
{
    // The game asks for the progress first, which links the player to the challenge
    $challenge->getProgressForPlayer($user->playerData()->id);
    $controller = new ChallengeController();
    $id = 'Timed:'.$challenge->id;
    $complete
        ? (fn () => $this->setChallengeAsCompleted($id, $user))->call($controller)
        : (fn () => $this->addProgressToChallenge($id, $progress, $user))->call($controller);
}

test('match experience unlocks tiers and only counts for matches that started during the event', function () {
    $event = app(GameEventEditor::class)->release(eventPass([eventCurrency('CurrencyA', 500), eventCurrency('CurrencyB', 200, 2000)]));
    $user = eventPlayer();
    $data = $user->playerData();

    eventService()->addMatchExperience($user, $data, 900, $event->starts_at->copy()->subMinute());
    expect(eventService()->experienceOf($event, $data))->toBe(0);

    eventService()->addMatchExperience($user, $data, 999, now());
    expect(eventService()->unlockedTierCount($event, $data))->toBe(0);
    eventService()->addMatchExperience($user, $data, 1, now());
    expect(eventService()->unlockedTierCount($event, $data))->toBe(1);

    // Started in time, reported after the end
    $this->travelTo($event->ends_at->copy()->addMinutes(20));
    eventService()->addMatchExperience($user, $data, 2000, $event->ends_at->copy()->subMinute());
    eventService()->addMatchExperience($user, $data, 5000, now());
    expect(eventService()->experienceOf($event, $data))->toBe(3000)
        ->and(eventService()->unlockedTierCount($event, $data))->toBe(2);
});

test('the end of a match adds its experience with the bonus, once', function () {
    (require database_path('migrations/2024_07_31_185625_create_archived_games_table.php'))->up();
    (require database_path('migrations/2026_12_12_060000_add_match_size_and_base_gains_to_archives.php'))->up();

    $event = app(GameEventEditor::class)->release(eventPass([eventCurrency('CurrencyA', 500)]));
    $user = eventPlayer();
    $user->playerData()->quitterState()->create();
    $user->playerData()->characterDataForCharacter(Characters::Smoke);

    $type = ExperienceEventType::TeamActions;
    $multipliers = ExperienceMultipliers::get();
    $multipliers->setEventTypeMultiplier($type, 2);
    $multipliers->save();

    $configuration = DB::table('match_configurations')->insertGetId(['name' => 'Test', 'enabled' => true, 'weight' => 1, 'hunters' => 1, 'runners' => 5, 'asset_path' => '']);
    $match = Str::uuid()->toString();
    DB::table('games')->insert(['id' => $match, 'status' => 'Closed', 'creator_user_id' => $user->id, 'match_configuration_id' => $configuration,
        'created_at' => now()->subMinutes(10), 'updated_at' => now()]);

    $request = ['data' => [
        'playerId' => $user->id, 'faction' => 'Runner', 'characterGroup' => 'RunnerGroupE', 'playtime' => 600, 'platform' => 'PC', 'hasQuit' => false,
        'characterState' => CharacterState::cases()[0]->value, 'matchId' => $match, 'matchGameMode' => 'x',
        'experienceEvents' => [['type' => $type->value, 'amount' => 300]], 'earnedCurrencies' => [], 'completedChallenges' => [],
    ]];
    $this->actingAs(User::find($user->id))->withoutMiddleware();
    $this->postJson('/api/v1/extensions/progression/playerEndOfMatch', $request)->assertOk();
    $this->postJson('/api/v1/extensions/progression/playerEndOfMatch', $request)->assertOk();

    expect(eventService()->experienceOf($event, $user->playerData()))->toBe(600);
});

test('a reward can be claimed once, and only when it is unlocked', function () {
    $head = eventItem('RN_X_Head_Item_Mask');
    $event = app(GameEventEditor::class)->release(eventPass([eventItemTier($head), eventCurrency('CurrencyA', 500)]));
    $user = eventPlayer();
    [$first, $second] = $event->tiers()->get()->all();
    eventService()->addMatchExperience($user, $user->playerData(), 1500, now());

    expect(fn () => eventService()->claim($user, $event, $second->id))->toThrow(GameEventException::class);

    $result = eventService()->claim($user, $event, $first->id);
    expect($result['claims'])->toHaveCount(1)
        ->and($result['claims'][0]->compensated)->toBeFalse()
        ->and($user->playerData()->inventory()->pluck('catalog_items.id')->all())->toBe([$head->id]);

    expect(fn () => eventService()->claim($user, $event, $first->id))->toThrow(GameEventException::class)
        ->and(eventService()->claim($user, $event)['claims'])->toBe([])
        ->and($user->playerData()->currency_a)->toBe(1000);
});

test('claiming everything adds up currencies and gives the outfit itself with its last piece', function () {
    $pieces = [eventItem('A_Item_Head'), eventItem('A_Item_Body')];
    $set = eventItem('A_Fullset_Item_Night', pieces: $pieces);
    $event = app(GameEventEditor::class)->release(eventPass([eventItemTier($pieces[0]), eventCurrency('CurrencyC', 300), eventItemTier($pieces[1])], set: $set));
    $user = eventPlayer();

    eventService()->addMatchExperience($user, $user->playerData(), 2000, now());
    eventService()->claim($user, $event);
    expect($user->playerData()->currency_c)->toBe(800)
        ->and($user->playerData()->inventory()->whereKey($set->id)->exists())->toBeFalse();

    eventService()->addMatchExperience($user, $user->playerData(), 1000, now());
    eventService()->claim($user, $event);
    expect($user->playerData()->inventory()->whereKey($set->id)->exists())->toBeTrue();
});

test('an item the player already owns becomes currency by its quality', function () {
    $epic = eventItem('A_Item_Epic');
    $other = eventItem('A_Item_Special', ItemQuality::Specialized);
    $event = app(GameEventEditor::class)->release(eventPass([eventItemTier($epic), eventItemTier($other)], ['compensation' => ['Epic' => ['currency' => 'CurrencyB', 'amount' => 777]]]));
    $user = eventPlayer();
    $user->playerData()->inventory()->attach([$epic->id, $other->id]);
    eventService()->addMatchExperience($user, $user->playerData(), 2000, now());

    $claims = eventService()->claim($user, $event)['claims'];
    expect(array_map(fn ($c) => [$c->reward_id, $c->amount, $c->compensated], $claims))->toBe([['CurrencyB', 777, true], ['CurrencyA', 800, true]])
        ->and($user->playerData()->currency_b)->toBe(500 + 777)
        ->and($user->playerData()->currency_a)->toBe(1000 + 800);
});

test('a claim waits for the match end of the same player', function () {
    // The lock name must stay the one playerEndOfMatch uses
    $source = file_get_contents(app_path('Http/Controllers/Api/Matchmaking/MatchmakingController.php'));
    expect($source)->toContain("Cache::lock('playerEndOfMatch' . \$user->id)")
        ->and(GameEventService::walletLockName('x'))->toBe('playerEndOfMatchx');
});

test('completed challenges unlock tiers in order, without granting anything by themselves', function () {
    $event = app(GameEventEditor::class)->release(challengeEvent([[EVENT_DELIVER, 50], [EVENT_REVIVE, 5]], [eventCurrency('CurrencyA', 500), eventCurrency('CurrencyB', 100)]));
    $user = eventPlayer();
    [$deliver, $revive] = $event->challenges()->with('timedChallenge')->get()->map->timedChallenge->all();

    // The second challenge first: it still unlocks the first tier
    eventReport($user, $revive, 0, complete: true);
    expect($user->playerData()->currency_a)->toBe(1000)
        ->and(eventService()->unlockedTierCount($event->fresh(), $user->playerData()))->toBe(1);

    // A late progress report does not take the completion back
    eventReport($user, $revive, 2);
    eventReport($user, $deliver, 49);
    expect(eventService()->unlockedTierCount($event->fresh(), $user->playerData()))->toBe(1);

    eventService()->claim($user, $event->fresh());
    expect($user->playerData()->currency_a)->toBe(1500)
        ->and($user->playerData()->currency_b)->toBe(500);
});

test('lowering a goal completes the challenge for players who are past it', function () {
    $event = app(GameEventEditor::class)->release(challengeEvent([[EVENT_DELIVER, 50]], [eventCurrency('CurrencyA', 500)]));
    $user = eventPlayer();
    eventReport($user, TimedChallenge::first(), 40);

    $data = eventPayload($event);
    $data['challenges'][0]['completion_value'] = 40;
    $event = app(GameEventEditor::class)->save($event, $data);

    expect(TimedChallenge::first()->completion_value)->toBe(40)
        ->and(eventService()->unlockedTierCount($event, $user->playerData()))->toBe(1);
});

test('a playtest is only seen by playtesters and admins, and starts right away', function () {
    $future = ['starts_at' => now()->addWeek()->format('Y-m-d\TH:i'), 'ends_at' => now()->addWeeks(2)->format('Y-m-d\TH:i')];
    $event = app(GameEventEditor::class)->startPlaytest(eventPass([eventCurrency('CurrencyA', 500)], $future));
    $tester = eventPlayer('Tester', Roles::Playtester);
    $normal = eventPlayer('Normal');

    foreach ([$tester, $normal] as $user)
        eventService()->addMatchExperience($user, $user->playerData(), 1000, now());

    expect(GameEvent::visibleTo($tester)->modelKeys())->toBe([$event->id])
        ->and(GameEvent::visibleTo($normal)->modelKeys())->toBe([])
        ->and(eventService()->experienceOf($event, $normal->playerData()))->toBe(0)
        ->and(eventService()->claim($tester, $event)['claims'])->toHaveCount(1)
        ->and(fn () => eventService()->claim($normal, $event))->toThrow(GameEventException::class);

    // Everybody starts at zero with the release, which waits for its start date
    $event = app(GameEventEditor::class)->release($event);
    expect(eventService()->experienceOf($event, $tester->playerData()))->toBe(0)
        ->and($event->claims()->count())->toBe(0)
        ->and($event->phase())->toBe('scheduled')
        ->and(GameEvent::visibleTo($tester)->all())->toBe([]);

    $this->travelTo(now()->addWeek()->addMinute());
    expect(GameEvent::visibleTo($normal)->modelKeys())->toBe([$event->id]);
});

test('getChallenges hides the challenges of a playtest from other players', function () {
    app(GameEventEditor::class)->startPlaytest(challengeEvent([[EVENT_DELIVER, 50]], [eventCurrency('CurrencyA', 500)]));
    $separate = new TimedChallenge();
    $separate->forceFill(['type' => 'Event', 'faction' => 'Runner', 'blueprint_path' => EVENT_REVIVE, 'completion_value' => 5,
        'start_time' => now()->subHour(), 'end_time' => now()->addDay(), 'rewards' => []])->save();

    $paths = function (User $user) {
        $response = $this->actingAs($user)->withoutMiddleware()
            ->postJson('/api/v1/extensions/challenges/getChallenges', ['data' => ['userId' => $user->id, 'challengeType' => 'Event']])
            ->assertOk();

        return array_column($response->json('challenges'), 'challengeBlueprint');
    };

    expect($paths(eventPlayer()))->toBe([EVENT_REVIVE])
        ->and($paths(eventPlayer('Tester', Roles::Playtester)))->toBe([EVENT_DELIVER, EVENT_REVIVE]);
});

test('a playtest of an already scheduled event shows its challenges right away', function () {
    $editor = app(GameEventEditor::class);
    $event = challengeEvent([[EVENT_DELIVER, 50]], [eventCurrency('CurrencyA', 500)]);
    $event = $editor->save($event, eventPayload($event, ['starts_at' => now()->addWeek()->format('Y-m-d\TH:i'), 'ends_at' => now()->addWeeks(2)->format('Y-m-d\TH:i')]));
    $event = $editor->release($event);
    expect(TimedChallenge::currentChallenges()->count())->toBe(0);

    $event = $editor->startPlaytest($event);
    expect(TimedChallenge::currentChallenges()->count())->toBe(1);

    // And they wait again for the start once it is released
    $editor->release($event);
    expect(TimedChallenge::currentChallenges()->count())->toBe(0);
});

test('a playtest that is over can be changed and released', function () {
    $this->withoutVite();
    $editor = app(GameEventEditor::class);
    $event = $editor->startPlaytest(eventPass([eventCurrency('CurrencyA', 500)]));
    $this->travelTo($event->claimUntil()->addMinute());
    $this->artisan('game-events:settle')->assertSuccessful();

    $this->actingAs(eventPlayer('Admin', Roles::Admin))->withoutMiddleware([\App\Http\Middleware\AccessLogger::class]);
    $this->get(route('game-events.edit', $event))->assertOk()->assertSee('Playtest over')->assertSee('Back to draft');

    $event = $editor->withdraw($event->fresh());
    $event = $editor->save($event, eventPayload($event, ['starts_at' => now()->subHour()->format('Y-m-d\TH:i'), 'ends_at' => now()->addWeek()->format('Y-m-d\TH:i')]));
    $editor->release($event);
    expect(GameEvent::visibleTo(eventPlayer())->modelKeys())->toBe([$event->id]);
});

test('a last piece that comes by inbox also brings the outfit itself', function () {
    $pieces = [eventItem('A_Item_Head'), eventItem('A_Item_Body')];
    $set = eventItem('A_Fullset_Item_Night', pieces: $pieces);
    $event = app(GameEventEditor::class)->release(eventPass(array_map(fn ($piece) => eventItemTier($piece), $pieces), set: $set));
    $complete = eventPlayer();
    $half = eventPlayer('Half');
    eventService()->addMatchExperience($complete, $complete->playerData(), 2000, now());
    eventService()->addMatchExperience($half, $half->playerData(), 1000, now());
    eventService()->claim($complete, $event, $event->tiers()->value('id'));

    $this->travelTo($event->claimUntil()->addMinute());
    $this->artisan('game-events:settle')->assertSuccessful();
    $items = fn (User $user) => array_column(InboxMessage::where('user_id', $user->id)->sole()->claimable, 'id');
    expect($items($complete))->toBe([$pieces[1]->id, $set->id])
        ->and($items($half))->toBe([$pieces[0]->id]);
});

test('extending an event moves the end of its challenges', function () {
    $event = app(GameEventEditor::class)->release(challengeEvent([[EVENT_DELIVER, 50]], [eventCurrency('CurrencyA', 500)]));
    $end = now()->addMonth()->startOfMinute();
    $id = TimedChallenge::first()->id;

    app(GameEventEditor::class)->save($event, eventPayload($event, ['ends_at' => $end->format('Y-m-d\TH:i')]));
    expect(TimedChallenge::first()->end_time->equalTo($end))->toBeTrue()
        ->and(TimedChallenge::first()->id)->toBe($id);
});

test('daily and weekly challenges avoid the challenges of an event', function () {
    app(GameEventEditor::class)->release(challengeEvent([[EVENT_DELIVER, 50]], [eventCurrency('CurrencyA', 500)]));
    $this->artisan('app:generate-timed-challenges')->assertSuccessful();

    expect(TimedChallenge::where('type', '!=', 'Event')->count())->toBeGreaterThan(0)
        ->and(TimedChallenge::where('type', '!=', 'Event')->where('blueprint_path', EVENT_DELIVER)->count())->toBe(0);
});

test('a running event refuses changes that take something from players', function () {
    $head = eventItem('A_Item_Head');
    $event = app(GameEventEditor::class)->release(eventPass([eventItemTier($head), eventCurrency('CurrencyA', 500)]));
    $user = eventPlayer();
    eventService()->addMatchExperience($user, $user->playerData(), 1000, now());
    eventService()->claim($user, $event);

    $refused = function (callable $change) use ($event) {
        $data = eventPayload($event);
        $change($data);
        expect(fn () => app(GameEventEditor::class)->save($event, $data))->toThrow(GameEventException::class);
    };

    $refused(fn (&$d) => $d['pages'][0]['tiers'][0] = [...$d['pages'][0]['tiers'][0], ...eventCurrency('CurrencyA', 1)]);
    $refused(fn (&$d) => array_pop($d['pages'][0]['tiers']));
    $refused(fn (&$d) => $d['pages'][0]['tiers'] = array_reverse($d['pages'][0]['tiers']));
    $refused(fn (&$d) => $d['pages'][0]['tiers'][1]['required_xp'] = 5000);
    $refused(fn (&$d) => $d['ends_at'] = now()->addDay()->format('Y-m-d\TH:i'));
    $refused(fn (&$d) => $d['starts_at'] = now()->addDay()->format('Y-m-d\TH:i'));
    $refused(fn (&$d) => $d['version'] = 1);
    expect(fn () => app(GameEventEditor::class)->withdraw($event->fresh()))->toThrow(GameEventException::class);

    // Allowed: other texts, less XP, another reward nobody has yet, one more at the end
    $data = eventPayload($event, ['name' => ['en' => 'New name', 'de' => 'Neuer Name']]);
    $data['pages'][0]['tiers'][1] = [...$data['pages'][0]['tiers'][1], 'amount' => 900, 'required_xp' => 500];
    $data['pages'][0]['tiers'][] = eventCurrency('CurrencyB', 50);
    $event = app(GameEventEditor::class)->save($event, $data);
    expect($event->name['de'])->toBe('Neuer Name')
        ->and($event->tiers->pluck('amount')->all())->toBe([1, 900, 50])
        ->and($event->claims()->count())->toBe(1);
});

test('what was not claimed goes to the inbox once, after the claim period', function () {
    $pieces = [eventItem('A_Item_Head'), eventItem('A_Item_Owned')];
    $tiers = [eventItemTier($pieces[0]), eventCurrency('CurrencyA', 500), eventCurrency('CurrencyA', 250), eventItemTier($pieces[1]), eventCurrency('CurrencyB', 99)];
    $event = app(GameEventEditor::class)->release(eventPass($tiers));
    $user = eventPlayer();
    $nothing = eventPlayer('Nothing unlocked');
    $user->playerData()->inventory()->attach($pieces[1]->id);
    eventService()->addMatchExperience($user, $user->playerData(), 4000, now());
    eventService()->addMatchExperience($nothing, $nothing->playerData(), 10, now());
    eventService()->claim($user, $event, $event->tiers()->where('position', 2)->value('id'));

    // Rewards can still be claimed after the end
    $this->travelTo($event->claimUntil()->subMinute());
    $this->artisan('game-events:settle')->assertSuccessful();
    expect(InboxMessage::count())->toBe(0)->and($event->fresh()->isVisibleTo($user))->toBeTrue();

    $this->travelTo($event->claimUntil()->addMinute());
    // Another message in the same second, the game could not tell the two apart
    $other = new InboxMessage();
    $other->forceFill(['received' => now()->startOfSecond(), 'user_id' => $user->id, 'title' => 't', 'body' => 'b', 'flag' => 'NEW', 'tag' => 't'])->save();
    $this->artisan('game-events:settle')->assertSuccessful();

    $message = InboxMessage::where('tag', 'Event')->sole();
    expect($message->user_id)->toBe($user->id)
        ->and($message->received->equalTo($other->received))->toBeFalse()
        // 250 left of the currency tiers, and 2000 for the owned epic item
        ->and($message->claimable)->toBe([
            ['type' => 'Currency', 'amount' => 2250, 'id' => 'CurrencyA'],
            ['type' => 'Inventory', 'amount' => 1, 'id' => $pieces[0]->id],
        ])
        ->and($event->fresh()->settled_at)->not->toBeNull();

    // Even when the event is handled again
    DB::table('game_events')->update(['settled_at' => null]);
    $this->artisan('game-events:settle')->assertSuccessful();
    expect(InboxMessage::where('tag', 'Event')->count())->toBe(1);
});

test('a playtest sends nothing to the inbox', function () {
    $event = app(GameEventEditor::class)->startPlaytest(eventPass([eventCurrency('CurrencyA', 500)]));
    $tester = eventPlayer('Tester', Roles::Playtester);
    eventService()->addMatchExperience($tester, $tester->playerData(), 1000, now());

    $this->travelTo($event->claimUntil()->addMinute());
    $this->artisan('game-events:settle')->assertSuccessful();
    expect(InboxMessage::count())->toBe(0)->and($event->fresh()->settled_at)->not->toBeNull();
});

test('incomplete events are not released', function () {
    $editor = app(GameEventEditor::class);
    $event = $editor->create('Empty', GameEventType::Challenges);
    expect(fn () => $editor->release($event))->toThrow(GameEventException::class)
        ->and($event->fresh()->status)->toBe(GameEventStatus::Draft);

    $event = challengeEvent([[EVENT_DELIVER, 50]], [eventCurrency('CurrencyA', 1), eventCurrency('CurrencyA', 1)]);
    expect(app(GameEventValidator::class)->check($event)['errors'])->toHaveCount(1)
        ->and(app(GameEventValidator::class)->check($event)['errors'][0])->toContain('1 challenge(s) do not match 2 reward(s)');
});

test('warnings name missing translations, double items and unused challenges', function () {
    $head = eventItem('A_Item_Head');
    $warnings = app(GameEventValidator::class)->check(eventPass([eventItemTier($head), eventItemTier($head)]))['warnings'];
    expect(implode("\n", $warnings))->toContain('The name is not translated to German')->toContain('Rewards 1 and 2 are the same item');

    $warnings = app(GameEventValidator::class)->check(challengeEvent([[EVENT_EXITS, 5]], [eventCurrency('CurrencyA', 1)]))['warnings'];
    expect(implode("\n", $warnings))->toContain('Challenge 1 was never used');
});

test('a pass that asks for more matches than players play gets a warning', function () {
    foreach ([0, 0, 1] as $day) {
        DB::table('archived_player_progressions')->insert(['user_id' => 'a', 'archived_game_id' => Str::uuid(), 'has_quit' => false,
            'played_character' => 'Smoke', 'character_state' => CharacterState::cases()[0]->value, 'gained_experience' => 500, 'experience_events' => '[]',
            'gained_currency_a' => 0, 'gained_currency_b' => 0, 'gained_currency_c' => 0, 'created_at' => now()->subDays($day), 'updated_at' => now()]);
    }
    // 1.5 matches on a day they play, 500 XP each
    $dates = ['starts_at' => now()->addDay()->format('Y-m-d\TH:i'), 'ends_at' => now()->addDays(11)->format('Y-m-d\TH:i')];
    $warnings = fn (int $xp) => implode("\n", app(GameEventValidator::class)->check(eventPass([eventCurrency('CurrencyA', 500, $xp)], $dates))['warnings']);

    expect($warnings(7500))->not->toContain('The whole track takes')
        ->and($warnings(10000))->toContain('The whole track takes about 20 matches, 2 on every day of the event. Players play 1.5 on a day they play.');
});

test('the start in the past is pointed out before a release', function () {
    $check = fn (GameEvent $event) => implode("\n", app(GameEventValidator::class)->check($event)['warnings']);
    $event = eventPass([eventCurrency('CurrencyA', 500)]);
    expect($check($event))->toContain('The start is in the past');
    expect($check(app(GameEventEditor::class)->release($event)))->not->toContain('The start is in the past');
});

test('the admin page counts players, finishers and rewards', function () {
    $pass = app(GameEventEditor::class)->release(eventPass([eventCurrency('CurrencyA', 500), eventCurrency('CurrencyA', 500)]));
    $challenges = app(GameEventEditor::class)->release(challengeEvent([[EVENT_DELIVER, 50], [EVENT_REVIVE, 5]], [eventCurrency('CurrencyA', 1), eventCurrency('CurrencyA', 1)]));
    [$deliver, $revive] = $challenges->challenges()->with('timedChallenge')->get()->map->timedChallenge->all();
    [$done, $half] = [eventPlayer('Done'), eventPlayer('Half')];
    eventPlayer('Not playing');

    eventService()->addMatchExperience($done, $done->playerData(), 2000, now());
    eventService()->addMatchExperience($half, $half->playerData(), 1999, now());
    eventService()->claim($done, $pass, $pass->tiers()->value('id'));
    eventReport($done, $deliver, 0, complete: true);
    eventReport($done, $revive, 5);
    eventReport($half, $deliver, 49);

    expect(eventService()->statistics($pass->fresh()))->toBe(['players' => 2, 'finished' => 1, 'claimed' => 1, 'mailed' => 0])
        ->and(eventService()->statistics($challenges->fresh()))->toBe(['players' => 2, 'finished' => 1, 'claimed' => 0, 'mailed' => 0]);
});

test('items tell which piece they are', function () {
    expect(GameEventPage::slotOf('RN_SUBAI_Head_STR001_Desert_Item_Life_in_the_Ruins'))->toBe('Head')
        ->and(GameEventPage::slotOf('HT_INQUISITOR_Lowerbody_OR001_TheChampion_Item'))->toBe('Lower body')
        ->and(GameEventPage::slotOf('HT_POACHER_ARH_STR001_Desert01_Relentless_Heat'))->toBe('Weapon')
        ->and(GameEventPage::slotOf('RN_SUBAI_Fullset_STR001_Desert_Item_Way_of_the_Warlord'))->toBeNull();
});

test('events the player cannot see are not sent, and cannot be claimed from', function () {
    $draft = eventPass([eventCurrency('CurrencyA', 500)]);
    $over = app(GameEventEditor::class)->release(eventPass([eventCurrency('CurrencyA', 500)]));
    $user = eventPlayer();
    eventService()->addMatchExperience($user, $user->playerData(), 1000, now());
    $this->actingAs($user)->withoutMiddleware();

    $this->travelTo($over->claimUntil()->addMinute());
    $this->getJson('/api/v1/extensions/events')->assertOk()->assertJsonPath('events', []);
    foreach ([$draft, $over] as $event)
        $this->postJson('/api/v1/extensions/events/claim', ['eventId' => $event->id])->assertStatus(410);
    expect($user->playerData()->currency_a)->toBe(1000);
});

test('only admins can change events', function () {
    $event = eventPass([eventCurrency('CurrencyA', 500)]);
    $this->actingAs(eventPlayer('Moderator', Roles::Playtester))->withoutMiddleware([\App\Http\Middleware\AccessLogger::class]);

    $this->post(route('game-events.store'), ['name' => 'x', 'type' => 'xp'])->assertForbidden();
    $this->get(route('game-events.edit', $event))->assertForbidden();
    $this->getJson(route('game-events.items', ['term' => 'head']))->assertForbidden();
    $this->putJson(route('game-events.update', $event), eventPayload($event))->assertForbidden();
    foreach (['duplicate', 'playtest', 'release', 'withdraw', 'end'] as $action)
        $this->post(route("game-events.$action", $event))->assertForbidden();
    $this->delete(route('game-events.destroy', $event))->assertForbidden();

    expect(GameEvent::count())->toBe(1)->and($event->fresh()->status)->toBe(GameEventStatus::Draft);
});

test('a copy is a draft without dates and leaves the original alone', function () {
    $event = app(GameEventEditor::class)->release(challengeEvent([[EVENT_DELIVER, 50]], [eventCurrency('CurrencyA', 500)]));
    $copy = app(GameEventEditor::class)->duplicate($event);

    expect($copy->status)->toBe(GameEventStatus::Draft)
        ->and($copy->starts_at)->toBeNull()
        ->and($copy->key)->not->toBe($event->key)
        ->and($copy->tiers()->count())->toBe(1)
        ->and($copy->challenges()->value('timed_challenge_id'))->toBeNull()
        ->and(TimedChallenge::count())->toBe(1);
});

test('the decoration of a running event is used unless the switch picks one', function () {
    $event = app(GameEventEditor::class)->release(eventPass([eventCurrency('CurrencyA', 500)], ['decoration' => SeasonalEvent::LunarNewYear->value]));
    expect(SeasonalEventSettings::current())->toBe(SeasonalEvent::LunarNewYear);

    app(GameEventEditor::class)->end($event->fresh());
    expect(SeasonalEventSettings::current())->toBeNull();
});

test('the game gets its events, claims, and is told when it cannot', function () {
    $head = eventItem('RN_X_Head_Item_Life_in_the_Ruins');
    $head->addGameplayTags(['Customization.RN.Character.Head', 'Runner.Smoke']);
    $set = eventItem('RN_X_Fullset_Item_Way_of_the_Warlord', pieces: [$head]);
    $event = eventPass([eventItemTier($head), eventCurrency('CurrencyA', 500)], ['name' => ['en' => 'Winter', 'de' => 'Winterlich'], 'pages' => [
        ['set_item_id' => $set->id, 'title' => [], 'tiers' => [eventItemTier($head), eventCurrency('CurrencyA', 500)]],
    ]]);
    app(GameEventEditor::class)->release($event);
    $user = eventPlayer();
    eventService()->addMatchExperience($user, $user->playerData(), 1200, now());

    $this->actingAs($user)->withoutMiddleware();
    $json = $this->getJson('/api/v1/extensions/events?language=de-DE')->assertOk()->json('events.0');
    expect($json['name'])->toBe('Winterlich')
        ->and($json['xp'])->toBe(1200)
        ->and($json['unlockedTiers'])->toBe(1)
        // The game knows the outfit's name in the player's language
        ->and($json['pages'][0]['title'])->toBe('')
        ->and($json['pages'][0]['setId'])->toBe(str_replace('-', '', $set->id))
        ->and(array_column($json['pages'][0]['tiers'], 'xp'))->toBe([1000, 2000])
        // The item is Fog's, the currency is nobody's
        ->and(array_column($json['pages'][0]['tiers'], 'character'))->toBe(['Smoke', null])
        ->and($json['pages'][0]['tiers'][0]['reward']['id'])->toBe(str_replace('-', '', $head->id));

    $this->postJson('/api/v1/extensions/events/claim', ['eventId' => $event->id])->assertOk()
        ->assertJsonPath('claimed.0.reward.type', 'inventory')
        ->assertJsonPath('event.claimedTiers', 1)
        ->assertJsonPath('wallet.0.balance', 1000);
    $this->postJson('/api/v1/extensions/events/claim', ['eventId' => $event->id, 'tierId' => $json['pages'][0]['tiers'][0]['id']])->assertStatus(409);
    $this->postJson('/api/v1/extensions/events/claim', ['eventId' => 999])->assertNotFound();
});

test('the Events screen gets and claims as plain lines', function () {
    $head = eventItem('RN_X_Head_Item_Mask');
    $head->addGameplayTags('Runner.Smoke');
    $event = eventPass([eventItemTier($head), eventCurrency('CurrencyB', 250)], ['name' => ['en' => "Winter | Pass\nLine"]]);
    app(GameEventEditor::class)->release($event);
    [$first, $second] = $event->tiers()->pluck('id')->all();
    $page = $event->pages()->value('id');
    $user = eventPlayer();
    eventService()->addMatchExperience($user, $user->playerData(), 1200, now());
    $this->actingAs($user)->withoutMiddleware();
    $time = now()->getTimestamp();
    $hex = str_replace('-', '', $head->id);

    $response = $this->get('/api/v1/extensions/events?format=lines&language=de')->assertOk();
    expect($response->headers->get('Content-Type'))->toStartWith('text/plain');
    $lines = explode("\n", $response->getContent());
    expect($lines)->toBe([
        "v|1|$time",
        'wallet|1000|500|500',
        "event|{$event->id}|winter-pass|xp|{$event->starts_at->getTimestamp()}|{$event->ends_at->getTimestamp()}|{$event->claimUntil()->getTimestamp()}|0|1200|1|0|2||Winter / Pass Line",
        "page|{$event->id}|0|||Page",
        "tier|{$event->id}|1|$first|0|1000|i|$hex|1|Smoke|1|0",
        "tier|{$event->id}|2|$second|0|2000|c|CurrencyB|250||0|0",
        "item|$hex|h|Epic||||Mask",
        $lines[7],
        '',
    ]);
    // What the screen cannot know by itself comes after the events: here an item the game files do not have
    expect($lines[7])->toMatch('/^sig\\|[0-9a-f]{12}$/');

    // Values in the address, as the exe's bridge sends them
    $lines = explode("\n", $this->post("/api/v1/extensions/events/claim?format=lines&eventId={$event->id}&tierId=$first&n=7")->assertOk()->getContent());
    expect($lines[2])->toBe("claim|7|200|{$event->id}|$first|")
        ->and($lines[5])->toBe("tier|{$event->id}|1|$first|0|1000|i|$hex|1|Smoke|1|1");

    // Several clicks at once, one of them sent twice and one still locked: only what can be claimed is, without an error
    eventService()->addMatchExperience($user, $user->playerData(), 800, now());
    $lines = explode("\n", $this->post("/api/v1/extensions/events/claim?format=lines&n=12&tierIds=$first,$second,999,")->assertOk()->getContent());
    expect($lines[2])->toBe("claim|12|200|0|$second|")
        ->and($lines[1])->toBe('wallet|1000|750|500')
        ->and($lines[6])->toBe("tier|{$event->id}|2|$second|0|2000|c|CurrencyB|250||1|1");
    DB::table('game_event_claims')->where('game_event_tier_id', $second)->delete();
    DB::table('game_event_progress')->update(['xp' => 1200]);
    DB::table('player_data')->update(['currency_b' => 500]);

    // Refused: the status is in the text, the answer itself is still 200
    $lines = explode("\n", $this->post("/api/v1/extensions/events/claim?format=lines&eventId={$event->id}&tierId=$second&n=8")->assertOk()->getContent());
    expect($lines)->toBe(["v|1|$time", 'wallet|1000|500|500', "claim|8|409|{$event->id}||This reward is locked or already claimed.", ''])
        ->and(explode("\n", $this->post('/api/v1/extensions/events/claim?format=lines&n=9')->assertOk()->getContent())[2])->toStartWith('claim|9|422|0||');
});

test('events are an admin tool for admins only', function () {
    expect(AdminToolController::getAllTools())->toContain(GameEventsController::class)
        ->and(GameEventsController::getNeededPermission())->toBe(Permissions::GAME_EVENTS->value)
        ->and(Route::has(GameEventsController::class))->toBeTrue()
        ->and(Permission::findByName(Permissions::GAME_EVENTS->value)->roles->pluck('name')->all())->toBe([Roles::Admin->value]);
});

test('the admin pages open and save', function () {
    $this->withoutVite();
    $head = eventItem('RN_X_Head_Item_Life_in_the_Ruins');
    eventItem('RN_X_Fullset_Item_Set', pieces: [$head]);
    $admin = eventPlayer('Admin', Roles::Admin);
    $this->actingAs($admin)->withoutMiddleware([\App\Http\Middleware\AccessLogger::class]);

    $this->post(route('game-events.store'), ['name' => 'Test </script> event', 'type' => 'xp'])->assertRedirect();
    $event = GameEvent::sole();
    $this->get(route(GameEventsController::class))->assertOk()->assertSee('Test &lt;/script&gt; event', false);
    $this->get(route('game-events.edit', $event))->assertOk()->assertDontSee('Test </script> event', false)->assertSee('The track has no rewards.');
    $head->addGameplayTags('Hunter.Poacher');
    $this->getJson(route('game-events.items', ['term' => 'life in']))->assertOk()->assertJsonPath('0.id', $head->id)->assertJsonPath('0.character', 'Poacher');

    $data = eventPayload($event, ['pages' => [['title' => ['en' => 'P'], 'tiers' => [eventItemTier($head)]]]]);
    $this->putJson(route('game-events.update', $event), $data)->assertOk();
    expect($event->tiers()->count())->toBe(1);
    // Saved from an older page
    $this->putJson(route('game-events.update', $event), $data)->assertStatus(409);
    $data['pages'][0]['tiers'][0]['reward_id'] = 'nonsense';
    $this->putJson(route('game-events.update', $event), $data)->assertStatus(422);

    $this->post(route('game-events.release', $event))->assertRedirect();
    expect($event->fresh()->phase())->toBe('live');
    $this->get(route('game-events.edit', $event))->assertOk();

    $this->actingAs(eventPlayer('Moderator', Roles::Playtester))->get(route(GameEventsController::class))->assertForbidden();
});

test('the migration can be rolled back', function () {
    (require database_path('migrations/2026_12_24_230000_create_game_events_tables.php'))->down();
    expect(Schema::hasTable('game_events'))->toBeFalse()
        ->and(Schema::hasColumn('timed_challenges', 'game_event_id'))->toBeFalse();
});

test('the Events screen gets the assets and texts of rewards and challenges', function () {
    $head = eventItem('RN_X_Head_Item_Mask');
    $head->addGameplayTags('Runner.Smoke');
    $hex = str_replace('-', '', $head->id);
    eventAssets([
        'items' => [strtoupper($hex) => ['path' => '/Game/Items/X.X', 'table' => '/Game/StringTables/T.T', 'key' => 'X_NAME', 'name' => 'Mask', 'deps' => ['/Game/A.A', '/Game/B.B']]],
        'challenges' => ['/Game/Challenges/Challenge_Deliver_Runner.Challenge_Deliver_Runner' => ['table' => '/Game/StringTables/Challenges.Challenges', 'key' => 'Runner_Deliver_DESC']],
    ]);

    $event = eventPass([eventItemTier($head), eventCurrency('CurrencyB', 250)]);
    app(GameEventEditor::class)->release($event);
    $user = eventPlayer();
    $this->actingAs($user)->withoutMiddleware();

    $lines = explode("\n", $this->get('/api/v1/extensions/events?format=lines')->assertOk()->getContent());
    $sig = $lines[count($lines) - 2];
    expect(array_slice($lines, 6, 3))->toBe([
        "item|$hex|h|Epic|/Game/Items/X.X|/Game/StringTables/T.T|X_NAME|Mask",
        "dep|$hex|/Game/A.A",
        "dep|$hex|/Game/B.B",
    ])->and($sig)->toStartWith('sig|');

    // Progress does not change the signature, the track does
    eventService()->addMatchExperience($user, $user->playerData(), 1200, now());
    $again = explode("\n", $this->get('/api/v1/extensions/events?format=lines')->getContent());
    expect($again[count($again) - 2])->toBe($sig);
    $first = $event->tiers()->value('id');
    $claim = $this->post("/api/v1/extensions/events/claim?format=lines&n=1&tierIds=$first,")->assertOk()->getContent();
    expect($claim)->not->toContain('item|')->not->toContain('sig|');

    $event->tiers()->where('reward_type', RewardType::Currency)->update(['amount' => 300]);
    $changed = explode("\n", $this->get('/api/v1/extensions/events?format=lines')->getContent());
    expect($changed[count($changed) - 2])->toStartWith('sig|')->not->toBe($sig);
    EventAssets::use(null);
});

test('the editor says which rewards the Events screen cannot picture', function () {
    $items = collect([
        'head' => ['RN_X_Head_STR001_A_Item_Mask', 'Runner.Smoke'], 'second' => ['RN_X_Head_STR002_B_Item_Hood', 'Runner.Smoke'],
        'other' => ['RN_Y_UpperBody_STR001_C_Item_Coat', 'Runner.Ink'], 'weapon' => ['HT_POACHER_ARH_STR001_Black_Night', null],
        'unknown' => ['RN_X_Vambrace_STR001_D_Item_Glove', 'Runner.Smoke'],
    ])->map(function (array $spec) {
        $item = eventItem($spec[0]);
        if ($spec[1] !== null)
            $item->addGameplayTags($spec[1]);

        return $item;
    });
    eventAssets(['challenges' => [], 'items' => $items->except('unknown')
        ->mapWithKeys(fn ($item) => [strtoupper(str_replace('-', '', $item->id)) => ['path' => '/Game/X.X', 'table' => '', 'key' => '', 'name' => 'X', 'deps' => []]])->all()]);

    $event = eventPass($items->map(fn ($item) => eventItemTier($item))->values()->all());
    $warnings = collect(app(GameEventValidator::class)->check($event)['warnings']);
    // The second head and the coat of another character have no picture, a weapon skin has
    expect($warnings->first(fn ($warning) => str_contains($warning, 'shown by name only')))->toStartWith('Rewards 2 and 3 are shown by name only')
        ->and($warnings->first(fn ($warning) => str_contains($warning, 'game files have nothing')))->toContain('"Glove" (reward 5)');

    // Challenge events are one page in the game, and get the game's own text of every challenge
    $challenges = challengeEvent([[EVENT_EXITS, 5]], [eventCurrency('CurrencyA', 1)]);
    $editor = app(GameEventEditor::class);
    expect(collect(app(GameEventValidator::class)->check($challenges)['warnings'])->contains(fn ($warning) => str_contains($warning, 'as one page')))->toBeFalse();
    eventAssets(['items' => [], 'challenges' => [EVENT_EXITS => ['table' => '/Game/StringTables/Challenges.Challenges', 'key' => 'Runner_Exit_DESC']]]);
    $editor->release($challenges);
    $this->actingAs(eventPlayer())->withoutMiddleware();
    $lines = explode("\n", $this->get('/api/v1/extensions/events?format=lines')->assertOk()->getContent());
    $text = collect($lines)->first(fn ($line) => str_starts_with($line, 'cht|'));
    expect($text)->toStartWith("cht|{$challenges->id}|0|/Game/StringTables/Challenges.Challenges|Runner_Exit_DESC|")->toContain('{0}');
    EventAssets::use(null);
});

test('a Hunter holds a skin of its signature weapon only', function () {
    $items = collect(['head' => 'HT_VETERAN_Head_STR005_Winter_Item_Mask', 'launcher' => 'HT_VETERAN_GL_STR004_Black_Nuclear_Fire', 'shotgun' => 'HT_VETERAN_SHA_STR005_Winter_Heralds'])
        ->map(function (string $name) {
            $item = eventItem($name);
            $item->addGameplayTags('Hunter.Mass');

            return $item;
        });
    eventAssets(['challenges' => [], 'items' => $items
        ->mapWithKeys(fn ($item) => [strtoupper(str_replace('-', '', $item->id)) => ['path' => '/Game/X.X', 'table' => '', 'key' => '', 'name' => 'X', 'deps' => []]])->all()]);

    expect(GameEventPage::weaponOf('HT_VETERAN_SHA_STR005_Winter_Heralds'))->toBe('SHA')->and(GameEventPage::weaponOf('HT_VETERAN_Head_STR005_Winter_Item_Mask'))->toBeNull();
    $event = eventPass($items->map(fn ($item) => eventItemTier($item))->values()->all());
    $warning = collect(app(GameEventValidator::class)->check($event)['warnings'])->first(fn ($warning) => str_contains($warning, 'has its picture on the card'));
    // One weapon per page has a picture: the launcher here. Alone, the shotgun has one too, but she does not hold it
    expect($warning)->toBeNull();
    $event = eventPass($items->only('head', 'shotgun')->map(fn ($item) => eventItemTier($item))->values()->all());
    $warnings = collect(app(GameEventValidator::class)->check($event)['warnings']);
    expect($warnings->first(fn ($warning) => str_contains($warning, 'has its picture on the card')))->toStartWith('The weapon of reward 2 has')
        ->and($warnings->first(fn ($warning) => str_contains($warning, 'shown by name only')))->toBeNull();
    EventAssets::use(null);
});

test('weapon skins of every kind are known as weapons, mastery weapons are not', function () {
    foreach (['HT_POACHER_ARH_DBD_Dark_Malevolence', 'HT_VETERAN_GL_Prestige002_Declare_War', 'HT_OG_SRB_TheFirm_The_Firm', 'HT_CIRCUITBREAKER_SDG_Frostbite_Frostbite', 'HT_STALKER_SRD_STR001_Black_Join_Us'] as $name)
        expect(GameEventPage::slotOf($name))->toBe('Weapon');
    expect(GameEventPage::slotOf('HT_AssaultRifle_001_Snake_Bite'))->toBeNull();
});

test('weapons that were left behind get the rarity of their outfit', function () {
    $weapon = eventItem('HT_INQUISITOR_SHD_STR001_Provocator_Suppression');
    DB::table('catalog_items')->where('id', $weapon->id)->update(['id' => '55CF5EF1-4AFD-A4A8-A6C9-FD9DE572C572', 'meta_quality' => 'Specialized']);
    (require database_path('migrations/2026_12_27_120000_set_weapons_rarity.php'))->up();
    expect(DB::table('catalog_items')->where('display_name', $weapon->display_name)->value('meta_quality'))->toBe('Epic');
});

test('the picture of an event shows the chosen characters, with or without a page, in the order they were chosen', function () {
    $fog = eventItem('RN_FOG_Head_STR001_A_Item_Hood');
    $fog->addGameplayTags('Runner.Smoke');
    $veteran = eventItem('HT_VETERAN_Head_STR001_Rust_Item_Mask');
    $veteran->addGameplayTags('Hunter.Mass');
    $inquisitor = eventItem('HT_INQUISITOR_Head_STR001_Bushmen_Item_Helmet');
    $inquisitor->addGameplayTags('Hunter.Inquisitor');
    eventAssets(['challenges' => [], 'items' => []]);

    $editor = app(GameEventEditor::class);
    $event = $editor->create('Winter Pass', GameEventType::Xp);
    $page = fn (CatalogItem $item) => ['title' => ['en' => 'Page'], 'tiers' => [eventItemTier($item)]];
    $event = $editor->save($event, eventPayload($event, ['pages' => [$page($fog), $page($veteran), $page($inquisitor)]]));
    $editor->release($event);
    $this->actingAs(eventPlayer())->withoutMiddleware();
    $get = fn () => explode("\n", $this->get('/api/v1/extensions/events?format=lines')->assertOk()->getContent());

    // Nobody chosen: no line, the screen takes everyone who has a page
    $lines = $get();
    expect(collect($lines)->contains(fn ($line) => str_starts_with($line, 'art|')))->toBeFalse();
    $sig = $lines[count($lines) - 2];

    // Chosen: exactly these, also the one without a page
    $event->update(['characters' => ['Inquisitor', 'Stalker', 'Mass']]);
    $lines = $get();
    expect($lines)->toContain("art|{$event->id}|Inquisitor,Stalker,Mass")->and($lines[count($lines) - 2])->not->toBe($sig);
    expect(collect(app(GameEventValidator::class)->check($event->fresh())['warnings'])->contains(fn ($warning) => str_contains($warning, 'picture of the event')))->toBeFalse();

    $event->update(['characters' => ['Runner', 'Inquisitor', 'Stalker', 'Mass']]);
    expect($get())->toContain("art|{$event->id}|Runner,Inquisitor,Stalker,Mass");
    expect(collect(app(GameEventValidator::class)->check($event->fresh())['warnings'])->contains(fn ($warning) => str_contains($warning, 'chosen characters')))->toBeFalse();
    EventAssets::use(null);
});

test('an item that changed hands belongs to its new character only', function () {
    $item = eventItem('RN_RUNNER_Head_OGP_PROG001_Mask001_Item_Recon');
    $item->addGameplayTags(['Customization.RN.Character.Head', 'Runner.Smoke']);
    expect(GameEventPage::charactersOf([$item->id]))->toBe([$item->id => 'Smoke']);

    // What the import does now, it used to leave the old tag
    $item->setGameplayTags(['Customization.RN.Character.Head', 'Runner.Runner']);
    expect(GameEventPage::charactersOf([$item->id]))->toBe([$item->id => 'Runner'])
        ->and($item->getGameplayTags())->toEqualCanonicalizing(['Customization.RN.Character.Head', 'Runner.Runner']);

    // Emblems are for everybody
    $item->addGameplayTags('Runner.Ink');
    expect(GameEventPage::charactersOf([$item->id]))->toBe([]);
});

test('the migration gives Deadfall his items and event pages back', function () {
    $old = eventItem('RN_RUNNER_Head_OGP_PROG001_Mask001_Item_Recon');
    $old->addGameplayTags(['Runner.Smoke', 'Runner.Runner']);
    $older = eventItem('RN_FOG_SMOKE_UpperBody_OGRookie_Item_Rookie');
    $older->addGameplayTags('Runner.Smoke');
    $fog = eventItem('RN_FOG_SMOKE_Head_STR001_A_Item_Hood');
    $fog->addGameplayTags('Runner.Smoke');
    $emblem = eventItem('RN_PROG_001_Logo003_Alliance');
    $emblem->addGameplayTags(['Runner.Smoke', 'Runner.Runner']);

    $editor = app(GameEventEditor::class);
    $page = fn (CatalogItem ...$items) => ['title' => ['en' => 'Page'], 'character' => 'Smoke', 'tiers' => array_map(fn ($item) => eventItemTier($item), $items)];
    $deadfall = $editor->create('Deadfall', GameEventType::Xp);
    $deadfall = $editor->save($deadfall, eventPayload($deadfall, ['characters' => ['Ink', 'Smoke'], 'pages' => [$page($old, $older)]]));
    $both = $editor->create('Both', GameEventType::Xp);
    $both = $editor->save($both, eventPayload($both, ['characters' => ['Smoke'], 'pages' => [$page($old), $page($fog)]]));

    $migration = require database_path('migrations/2026_12_27_110000_deadfall_items_are_not_fogs.php');
    $migration->up();
    $migration->up();

    expect(GameEventPage::charactersOf([$old->id, $older->id, $fog->id, $emblem->id]))->toEqualCanonicalizing([$old->id => 'Runner', $older->id => 'Runner', $fog->id => 'Smoke'])
        ->and($emblem->getGameplayTags())->toHaveCount(2)
        ->and($deadfall->fresh()->pages->pluck('character')->all())->toBe(['Runner'])
        ->and($deadfall->fresh()->characters)->toBe(['Ink', 'Runner'])
        ->and($both->fresh()->pages->pluck('character')->all())->toBe(['Runner', 'Smoke'])
        ->and($both->fresh()->characters)->toBe(['Smoke']);
});

test('emblems are rewards of their own, shown as charms', function () {
    foreach (['HT_DEFT_001_Logo002_Rebuild' => 'Rebuild', 'RN_PROG_003_Logo003_Bolt_from_the_Blue' => 'Bolt from the Blue', 'HT_PROG_001_Logo001_Sub-aqua' => 'Sub-aqua'] as $name => $readable) {
        expect(GameEventPage::slotOf($name))->toBe('Emblem')
            ->and(GameEventPage::readableItemName($name))->toBe($readable);
    }
    expect(GameEventPage::slotOf('HT_DEFT_001_Logo000_No_Emblem'))->toBeNull();

    $emblems = collect(['Longhorn', 'Joker', 'Menhit', 'Betrayal', 'Alliance', 'Outpost'])->map(function (string $name, int $i) {
        $item = eventItem('RN_PROG_009_Logo00'.($i + 1).'_'.$name);
        $item->addGameplayTags(['Customization.RN.Section.Logos', 'Runner.Smoke', 'Hunter.Poacher']);

        return $item;
    });
    $weapon = eventItem('HT_VETERAN_GL_STR004_Black_Nuclear_Fire');
    $head = eventItem('RN_X_Head_STR001_A_Item_Mask');
    $head->addGameplayTags('Runner.Ink');
    eventAssets(['challenges' => [], 'items' => $emblems->concat([$weapon, $head])
        ->mapWithKeys(fn ($item) => [strtoupper(str_replace('-', '', $item->id)) => ['path' => '/Game/X.X', 'table' => '', 'key' => '', 'name' => 'X', 'deps' => []]])->all()]);

    // Five charms have a picture on a page, the sixth has its name only
    $warnings = fn ($event) => collect(app(GameEventValidator::class)->check($event)['warnings']);
    $event = eventPass($emblems->map(fn ($item) => eventItemTier($item))->all());
    expect($warnings($event)->first(fn ($warning) => str_contains($warning, 'shown by name only')))->toStartWith('Reward 6 is shown by name only');
    $event = eventPass($emblems->take(5)->map(fn ($item) => eventItemTier($item))->all());
    expect($warnings($event)->contains(fn ($warning) => str_contains($warning, 'shown by name only')))->toBeFalse();

    // Nobody is chosen for the page: a Hunter shows it, unless another item says who it is
    $event->pages()->update(['character' => null]);
    $this->actingAs(eventPlayer())->withoutMiddleware();
    $lines = function ($event) {
        GameEvent::where('id', '!=', $event->id)->update(['status' => GameEventStatus::Draft]);
        app(GameEventEditor::class)->release($event->fresh());

        return collect(explode("\n", $this->get('/api/v1/extensions/events?format=lines')->assertOk()->getContent()));
    };
    $page = fn ($lines) => explode('|', $lines->first(fn ($line) => str_starts_with($line, 'page|')))[3];
    $answer = $lines($event);
    expect($page($answer))->toBe('Poacher');
    $hex = strtoupper(str_replace('-', '', $emblems[0]->id));
    expect($answer->contains(fn ($line) => str_starts_with(strtoupper($line), "ITEM|$hex|E|")))->toBeTrue();

    foreach ([$weapon, $head] as $other) {
        $event = eventPass([eventItemTier($emblems[0]), eventItemTier($other)]);
        $event->pages()->update(['character' => null]);
        expect($page($lines($event)))->toBe('');
    }
    EventAssets::use(null);
});

test('the editor offers the emblems nobody has yet', function () {
    $ids = ['89770D34-45B8-879E-5F55-179BBBB7F65C' => 'RN_PROG_003_Logo004_Longhorn', '8BFBDF0E-4F42-E12B-E8B1-5D8B8124003C' => 'RN_EVNT_001_Logo001_Developer',
        '409327B0-47F7-72D9-7FBF-E8B6E1D251B3' => 'HT_DEFT_001_Logo001_Default'];
    foreach ($ids as $id => $name) {
        DB::table('catalog_items')->where('id', strtolower($id))->delete();
        DB::table('catalog_items')->where('id', eventItem($name)->id)->update(['id' => strtolower($id)]);
    }
    $this->withoutVite();
    $this->actingAs(eventPlayer('Admin', Roles::Admin))->withoutMiddleware([\App\Http\Middleware\AccessLogger::class]);
    $event = eventPass([['reward_type' => 'inventory', 'reward_id' => strtolower('8BFBDF0E-4F42-E12B-E8B1-5D8B8124003C'), 'amount' => 1, 'required_xp' => 1000]]);
    $options = $this->get(route('game-events.edit', $event))->assertOk()->viewData('options');
    expect(collect($options['emblems'])->pluck('name'))->toContain('Longhorn')->not->toContain('Developer')->not->toContain('Default');
    expect(collect(app(GameEventValidator::class)->check($event)['warnings'])->first(fn ($warning) => str_contains($warning, 'is no reward')))->toStartWith('"Developer" (reward 1)');
    expect(collect($this->getJson(route('game-events.items', ['term' => 'charm']))->json())->pluck('name'))->toContain('Longhorn');
});
