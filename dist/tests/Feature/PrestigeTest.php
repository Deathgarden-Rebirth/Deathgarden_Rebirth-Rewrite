<?php

use App\Enums\Game\Characters;
use App\Enums\Game\ItemGroupType;
use App\Enums\Game\ItemOrigin;
use App\Enums\Game\ItemQuality;
use App\Helper\Uuid\UuidHelper;
use App\Http\Controllers\Api\Player\PlayerController;
use App\Models\Game\CatalogItem;
use App\Models\Game\PrestigeReward;
use App\Models\User\PlayerData;
use App\Models\User\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/*
 * The game gives up on a request after 20 seconds, but the server finishes it. The prestige then looked like it failed
 * although it was saved. These tests keep the request small, all-or-nothing and safe to repeat.
 */
beforeEach(function () {
    Cache::flush();
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.url' => null, 'database.connections.sqlite.foreign_key_constraints' => false]);
    DB::purge('sqlite');

    foreach (glob(database_path('migrations/*.php')) as $file) {
        if (preg_match('/users_table|_to_user|_to_users|catalog|player_data|character_data|inventory|challenge|picked|prestige|currency|quitter/', basename($file)) !== 1)
            continue;
        // Migrations that change data or indexes in a way only MySQL knows are not needed here
        try { (require $file)->up(); } catch (Throwable) {}
    }

    $this->character = Characters::Stalker;
    $this->config = $this->character->getCharacter()->getItemConfigClass();
    $this->characterId = $this->config::getCharacterId()->toString();

    $names = [$this->characterId => 'HT_Character_Stalker'];
    foreach (UuidHelper::convertFromHexToUuidCollecton($this->config::getAllItems(), true) as $n => $id)
        $names[(string) $id] ??= "HT_Item_010_$n";
    foreach ($names as $id => $name)
        prestigeItem($id, $name);

    $this->rewards = [];
    foreach ([10000, 10500, 11000, 11500] as $cost) {
        $reward = prestigeItem((string) Str::uuid(), 'HT_Reward')->id;
        $level = new PrestigeReward();
        $level->forceFill(['catalog_item_id' => $this->characterId, 'cost_currency_a' => 0, 'cost_currency_b' => 0, 'cost_currency_c' => $cost])->save();
        $level->rewardItems()->forceCreate(['prestige_reward_id' => $level->id, 'catalog_item_id' => $reward, 'amount' => 1]);
        $this->rewards[] = $reward;
    }
    foreach ([12000 => 5000, 12500 => 7500, 13000 => 10000, 13500 => 15000] as $cost => $amount) {
        $level = new PrestigeReward();
        $level->forceFill(['catalog_item_id' => $this->characterId, 'cost_currency_a' => 0, 'cost_currency_b' => 0, 'cost_currency_c' => $cost])->save();
        $level->rewardItems()->create(['currency' => 'CurrencyB', 'amount' => $amount]);
    }

    $user = new User();
    $user->forceFill(['id' => (string) Str::uuid(), 'steam_id' => 1, 'last_known_username' => 'Tester', 'source' => 'steam'])->save();
    Auth::login($user);
    (new PlayerData())->forceFill(['user_id' => $user->id])->save();
    $this->player = $user->playerData();
    $this->player->forceFill(['currency_c' => 50000])->save();
    levelAllPerks($this->player, array_keys($names));
    Route::post('/test/prestige', [PlayerController::class, 'resetCharacterProgressionForPrestige']);
});

function prestigeItem(string $id, string $name): CatalogItem
{
    $item = new CatalogItem();
    $item->forceFill(['id' => $id, 'display_name' => $name, 'initial_quantity' => 1, 'consumable' => false, 'purchasable' => true,
        'meta_min_player_level' => 0, 'meta_min_character_level' => 0, 'meta_is_unbreakable_fullset' => false, 'meta_origin' => ItemOrigin::cases()[0], 'meta_quality' => ItemQuality::cases()[0], 'meta_group_type' => ItemGroupType::cases()[0]])->save();
    return $item;
}

function levelAllPerks(PlayerData $player, array $ids): void
{
    $player->inventory()->syncWithoutDetaching($ids);
}

function askForPrestige($test): array
{
    return json_decode($test->postJson('/test/prestige', ['data' => ['characterId' => $test->characterId]])->assertOk()->getContent(), true);
}

test('a prestige takes the price, resets the character and gives the reward', function () {
    $answer = askForPrestige($this);

    expect($answer['prestigelevel'])->toBe(1)
        ->and($answer['isCharacterItemReset'])->toBeTrue()
        ->and($answer['rewards'][0]['id'])->toBe($this->rewards[0])
        ->and($this->player->fresh()->currency_c)->toBe(40000)
        ->and($this->player->inventory()->whereKey($this->rewards[0])->exists())->toBeTrue()
        ->and($this->player->characterDataForCharacter($this->character)->prestige_level)->toBe(1);
});

test('asking again after a lost answer gives the same answer and costs nothing', function () {
    $first = askForPrestige($this);
    $second = askForPrestige($this);

    expect($second)->toBe($first)
        ->and($this->player->fresh()->currency_c)->toBe(40000)
        ->and($this->player->characterDataForCharacter($this->character)->prestige_level)->toBe(1);

    $this->travel(PlayerController::PRESTIGE_REPLY_SECONDS + 1)->seconds();
    expect(askForPrestige($this)['isCharacterItemReset'])->toBeFalse();
});

test('there are eight levels, the last four give currency, then no more', function () {
    $all = CatalogItem::where('display_name', 'like', 'HT_Item%')->pluck('id')->all();
    $currency = [5 => 5000, 6 => 7500, 7 => 10000, 8 => 15000];
    foreach (range(1, 8) as $level) {
        $this->player->fresh()->forceFill(['currency_b' => 100, 'currency_c' => 50000])->save();
        levelAllPerks($this->player, $all);
        $answer = askForPrestige($this);
        expect($answer['prestigelevel'])->toBe($level)
            ->and($this->player->fresh()->currency_b)->toBe(100 + ($currency[$level] ?? 0));
        if ($level > 4)
            expect($answer['rewards'])->toBe([['type' => 'currency', 'amount' => $currency[$level], 'id' => 'CurrencyB']]);
    }

    Cache::flush();
    levelAllPerks($this->player, $all);
    $answer = askForPrestige($this);
    expect($answer['prestigelevel'])->toBe(8)->and($answer['isCharacterItemReset'])->toBeFalse();
});

test('a character without prestige levels is refused', function () {
    PrestigeReward::query()->delete();
    expect(askForPrestige($this)['isCharacterItemReset'])->toBeFalse();
});

test('nothing is lost when something goes wrong in the middle', function () {
    $before = $this->player->inventory()->count();
    DB::beforeExecuting(function (string $query) {
        if (str_starts_with($query, 'update "player_data"'))
            throw new RuntimeException('database gone');
    });

    $this->postJson('/test/prestige', ['data' => ['characterId' => $this->characterId]])->assertServerError();

    expect($this->player->inventory()->count())->toBe($before)
        ->and($this->player->fresh()->currency_c)->toBe(50000)
        ->and($this->player->characterDataForCharacter($this->character)->prestige_level)->toBe(0);
});

test('the request stays small', function () {
    DB::enableQueryLog();
    askForPrestige($this);
    expect(count(DB::getQueryLog()))->toBeLessThan(30);
});
