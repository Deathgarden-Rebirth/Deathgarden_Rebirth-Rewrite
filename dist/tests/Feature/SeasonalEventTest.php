<?php

use App\Enums\Game\SeasonalEvent;
use App\Http\Controllers\Web\Admin\Tools\MatchConfigurationController;
use App\Http\Middleware\AdminPermissionCheck;
use App\Http\Requests\Api\Admin\Tools\SaveSeasonalEventRequest;
use App\Models\Admin\CurrencyMultipliers;
use App\Models\Admin\SeasonalEventSettings;
use App\Models\Game\Matchmaking\MatchConfiguration;
use App\Models\User\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

beforeEach(function () {
    Storage::fake('local');
    // The file based models keep their disk
    (new ReflectionProperty(\App\Models\AbstractFileBasedModel::class, 'disk'))->setValue(null, null);

    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.url' => null]);
    DB::purge('sqlite');
    (require database_path('migrations/2024_03_02_115041_create_match_configurations_table.php'))->up();
});

function seasonalMigration(): object
{
    return require database_path('migrations/2026_12_24_160000_add_seasonal_event_to_match_configurations.php');
}

function switchSeason(?int $startsAt = null, ?int $endsAt = null, int $mapShare = 50): void
{
    $settings = SeasonalEventSettings::get();
    $settings->event = SeasonalEvent::LunarNewYear->value;
    $settings->startsAt = $startsAt;
    $settings->endsAt = $endsAt;
    $settings->mapShare = $mapShare;
    $settings->save();
}

/** Regular configurations next to the ones the migration adds */
function matchConfigurations(): void
{
    foreach ([4, 5, 6] as $runners) {
        DB::table('match_configurations')->insert(['name' => "Regular 1v$runners", 'enabled' => true, 'weight' => 100, 'hunters' => 1, 'runners' => $runners, 'asset_path' => "regular$runners"]);
    }
    seasonalMigration()->up();
}

test('no seasonal event runs by default', function () {
    expect(SeasonalEventSettings::current())->toBeNull();
    $this->getJson('/api/match-bonuses')->assertOk()->assertJson(['seasonalEvent' => null, 'active' => false]);
});

test('the game gets the running event, and it is not a bonus', function () {
    switchSeason();

    $response = $this->getJson('/api/match-bonuses')->assertOk()->assertJson(['seasonalEvent' => 'LunarNewYear', 'active' => false, 'currencyActive' => false, 'xpActive' => false]);
    // the game looks for exactly this text
    expect($response->getContent())->toContain('"seasonalEvent":"LunarNewYear"');
});

test('the event starts and ends by itself', function () {
    $this->travelTo(now()->startOfHour());
    switchSeason(now()->addHour()->getTimestamp(), now()->addHours(3)->getTimestamp());

    expect(SeasonalEventSettings::current())->toBeNull()
        ->and(SeasonalEventSettings::get()->isPlanned())->toBeTrue();
    $this->travel(1)->hours();
    expect(SeasonalEventSettings::current())->toBe(SeasonalEvent::LunarNewYear);
    $this->travel(2)->hours();
    expect(SeasonalEventSettings::current())->toBeNull()
        ->and(SeasonalEventSettings::get()->isOver())->toBeTrue();
});

test('a bonus and the event do not touch each other', function () {
    $currency = CurrencyMultipliers::get();
    $currency->currencyA = 2;
    $currency->save();
    switchSeason();

    $this->getJson('/api/match-bonuses')->assertJson(['active' => true, 'iron' => 2, 'seasonalEvent' => 'LunarNewYear']);
});

test('the migration adds the event maps and keeps one that was added by hand', function () {
    $path = '/Game/Configuration/MatchConfig/MatchConfig_Rebirth_1v6_LunarNewYear.MatchConfig_Rebirth_1v6_LunarNewYear';
    DB::table('match_configurations')->insert(['name' => 'LNY Test', 'enabled' => false, 'weight' => 7, 'hunters' => 1, 'runners' => 6, 'asset_path' => $path]);

    seasonalMigration()->up();

    $rows = DB::table('match_configurations')->orderBy('runners')->get();
    expect($rows->pluck('runners')->map(fn ($n) => (int) $n)->all())->toBe([4, 5, 6])
        ->and($rows->pluck('seasonal_event')->unique()->all())->toBe(['LunarNewYear'])
        ->and($rows->last()->name)->toBe('LNY Test')
        ->and((int) $rows->last()->weight)->toBe(7);

    seasonalMigration()->down();
    expect(Schema::hasColumn('match_configurations', 'seasonal_event'))->toBeFalse()
        ->and(DB::table('match_configurations')->where('enabled', true)->count())->toBe(0);
});

test('event maps are only available while the event runs', function () {
    matchConfigurations();
    expect(MatchConfiguration::getAvailableMatchConfigs(6, 1)->whereNotNull('seasonal_event'))->toHaveCount(0)
        ->and(MatchConfiguration::getAvailableMatchConfigs(6, 1))->toHaveCount(3);

    switchSeason();
    expect(MatchConfiguration::getAvailableMatchConfigs(6, 1))->toHaveCount(6);

    switchSeason(endsAt: now()->subMinute()->getTimestamp());
    expect(MatchConfiguration::getAvailableMatchConfigs(6, 1))->toHaveCount(3);
});

test('the share decides how often the event map is played', function (int $share, int $runners, int $min, int $max) {
    matchConfigurations();
    switchSeason(mapShare: $share);

    $event = 0;
    for ($i = 0; $i < 400; $i++) {
        $configs = MatchConfiguration::getAvailableMatchConfigs($runners, 1);
        $config = MatchConfiguration::selectMatchConfig($configs, $runners, 1);
        expect($config->runners)->toBe($runners);
        $event += $config->seasonal_event !== null ? 1 : 0;
    }
    expect($event)->toBeGreaterThanOrEqual($min)->toBeLessThanOrEqual($max);
})->with([
    'never' => [0, 6, 0, 0],
    'half, 1v4' => [50, 4, 140, 260],
    'half, 1v5' => [50, 5, 140, 260],
    'always' => [100, 6, 400, 400],
]);

test('a lobby size without an event map keeps the normal rotation', function () {
    switchSeason(mapShare: 100);
    $regular = new MatchConfiguration(['name' => 'Regular', 'runners' => 5, 'hunters' => 1]);
    $configs = new Collection([$regular]);

    expect(MatchConfiguration::selectMatchConfig($configs, 5, 1))->toBe($regular);
});

test('the form checks event, times and share', function (array $input, bool $passes) {
    $request = SaveSeasonalEventRequest::create('/', 'POST', $input);

    expect(Validator::make($input, $request->rules())->passes())->toBe($passes);
})->with([
    'without times' => [['seasonal_event' => 'LunarNewYear', 'seasonal_map_share' => '50'], true],
    'with times' => [['seasonal_event' => 'LunarNewYear', 'seasonal_starts_at' => '2050-02-01T10:00', 'seasonal_ends_at' => '2050-02-15T10:00', 'seasonal_map_share' => '50'], true],
    'unknown event' => [['seasonal_event' => 'Summer', 'seasonal_map_share' => '50'], false],
    'ends before it starts' => [['seasonal_event' => 'LunarNewYear', 'seasonal_starts_at' => '2050-02-15T10:00', 'seasonal_ends_at' => '2050-02-01T10:00', 'seasonal_map_share' => '50'], false],
    'ended already' => [['seasonal_event' => 'LunarNewYear', 'seasonal_ends_at' => '2020-02-01T10:00', 'seasonal_map_share' => '50'], false],
    'more than all matches' => [['seasonal_event' => 'LunarNewYear', 'seasonal_map_share' => '101'], false],
]);

test('the switch is part of the match configuration page', function () {
    foreach (['save' => 'saveSeasonalEvent', 'end' => 'endSeasonalEvent'] as $name => $method) {
        expect(Route::getRoutes()->getByName("match-configuration.$name.seasonal-event")->getActionName())->toBe(MatchConfigurationController::class."@$method");
    }
});

test('the event is planned, switched on and switched off on the page', function () {
    $this->withoutVite();
    $this->withoutMiddleware(AdminPermissionCheck::class);
    // The form asks for the permission itself
    $admin = (new class extends User
    {
        public function can($abilities, $arguments = []): bool
        {
            return true;
        }
    })->forceFill(['id' => (string) Str::uuid(), 'last_known_username' => 'Admin']);
    $admin->exists = true;
    $this->actingAs($admin)->travelTo('2027-01-28 12:00:00');
    $page = fn () => $this->get(route(MatchConfigurationController::class))->assertOk();
    $save = fn (array $input) => $this->post(route('match-configuration.save.seasonal-event'), $input + ['seasonal_event' => 'LunarNewYear', 'seasonal_map_share' => 40]);

    $page()->assertSee('The game has its normal look.')->assertSee('Switch on')->assertDontSee('Switch off');

    $save(['seasonal_starts_at' => '2027-02-05T18:00', 'seasonal_ends_at' => '2027-02-21T10:00'])->assertSessionHas('alert-success');
    $page()->assertSee('Planned')->assertSee('Starts Fri 5 Feb, 18:00')->assertSee('and ends Sun 21 Feb, 10:00')->assertSee('value="2027-02-05T18:00"', false);
    $this->getJson('/api/match-bonuses')->assertJson(['seasonalEvent' => null]);

    $save([])->assertSessionHas('alert-success');
    $page()->assertSee('No end time: it runs until you switch it off.')->assertSee('Switch off')->assertSee('value="40"', false);
    $this->getJson('/api/match-bonuses')->assertJson(['seasonalEvent' => 'LunarNewYear']);

    $save(['seasonal_event' => 'Summer'])->assertSessionHasErrors('seasonal_event');

    $this->post(route('match-configuration.end.seasonal-event'))->assertSessionHas('alert-success');
    $page()->assertSee('The game has its normal look.');
    $this->getJson('/api/match-bonuses')->assertJson(['seasonalEvent' => null]);
});
