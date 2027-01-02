<?php

use App\Classes\Analytics\MatchAnalyticsQueries;
use App\Enums\Game\Characters;
use App\Enums\Game\Faction;
use App\Enums\Game\ItemGroupType;
use App\Enums\Game\MetadataGroup;
use App\Enums\Game\Runner;
use App\Helper\Uuid\UuidHelper;
use App\Http\Controllers\Web\Admin\Tools\GameEventsController;
use App\Http\Requests\Api\Admin\UserDetails\EditUserRequest;
use App\Models\Game\CatalogItem;
use App\Models\User\PlayerData;
use App\Models\User\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

const SKANDI_MIGRATION = 'migrations/2027_01_02_030000_add_skandi.php';
const SKANDI_ID = '5c03546e-9c68-57ff-83a5-84ecc6a89ed4';

beforeEach(function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.url' => null, 'database.connections.sqlite.foreign_key_constraints' => true]);
    DB::purge('sqlite');

    foreach (glob(database_path('migrations/*.php')) as $file) {
        if (preg_match('/users_table|_to_user|_to_users|catalog|player_data|player_equippment|character_data|inventory|challenge|picked|prestige|currency|quitter|archived_player/', basename($file)) !== 1)
            continue;
        // Migrations that change data or indexes in a way only MySQL knows are not needed here
        try { (require $file)->up(); } catch (Throwable) {}
    }

    // The characters and the items she shares with the others are in the catalog, she is not
    $own = [SKANDI_ID, ...skandiOutfit()];
    $characters = collect(Characters::cases())->map(fn (Characters $character) => $character->getCharacter()->getItemConfigClass()::getCharacterId()->toString());
    foreach (UuidHelper::convertFromHexToUuidCollecton(Runner::Skandi->getItemConfigClass()::getAllItems(), true)->concat($characters)->unique()->diff($own) as $id)
        skandiItem($id);
});

function skandiOutfit(): array
{
    return UuidHelper::convertFromHexToUuidCollecton(array_slice(Runner::Skandi->getItemConfigClass()::getDefaultEquipment(), 0, 4), true)->all();
}

function skandiItem(string $id): void
{
    (new CatalogItem())->forceFill([
        'id' => $id, 'display_name' => "Item $id", 'initial_quantity' => 0, 'consumable' => false, 'purchasable' => true, 'meta_min_player_level' => 0,
        'meta_min_character_level' => 0, 'meta_is_unbreakable_fullset' => false, 'meta_origin' => 'None', 'meta_quality' => 'Basic', 'meta_group_type' => '',
    ])->save();
}

function skandiPlayer(): PlayerData
{
    $user = new User();
    $user->forceFill(['id' => (string) Str::uuid(), 'steam_id' => random_int(1, PHP_INT_MAX), 'last_known_username' => 'Tester', 'source' => 'steam'])->save();

    return $user->playerData();
}

test('she is RunnerGroupH everywhere', function () {
    expect(ItemGroupType::from('RunnerGroupH')->getCharacter())->toBe(Characters::Skandi)
        ->and(MetadataGroup::from('RunnerGroupH')->getCharacter())->toBe(Characters::Skandi)
        ->and(Characters::Skandi->getgroup())->toBe(ItemGroupType::RunnerSkandi)
        ->and(Characters::Skandi->getTag())->toBe('Runner.Skandi')
        ->and(Runner::tryFromTag('Runner.Skandi'))->toBe(Runner::Skandi)
        ->and(Characters::tryFromUuid(Runner::Skandi->getItemConfigClass()::getCharacterId()))->toBe(Characters::Skandi);
});

test('no list of Scavengers forgets one', function () {
    expect(Faction::Runner->getCharacterList())->toEqualCanonicalizing(Runner::cases());

    foreach (Characters::cases() as $character) {
        expect(MatchAnalyticsQueries::CHARACTER_NAMES)->toHaveKey($character->value)
            ->and(GameEventsController::CHARACTER_NAMES)->toHaveKey($character->value)
            ->and(property_exists(EditUserRequest::class, 'level'.$character->value))->toBeTrue();
    }
});

test('the migration adds her to the catalog and to the players', function () {
    $player = skandiPlayer();
    DB::table('character_data')->where('character', 'Skandi')->delete();

    (require database_path(SKANDI_MIGRATION))->up();

    $item = CatalogItem::findOrFail(SKANDI_ID);
    expect($item->meta_group_type)->toBe(ItemGroupType::RunnerSkandi)
        ->and($item->purchasable)->toBeFalse()
        ->and($item->isForSale())->toBeFalse()
        ->and($item->getGameplayTags())->toBe(['Entity.Character'])
        ->and($item->itemAssignments()->count())->toBeGreaterThan(5)
        ->and($item->prestigeRewards()->count())->toBe(8);

    foreach (skandiOutfit() as $id)
        expect(CatalogItem::findOrFail($id)->getGameplayTags())->toContain('Runner.Skandi');

    $owned = $player->inventory()->pluck('catalog_items.id')->all();
    expect(array_diff(skandiOutfit(), $owned))->toBe([])
        ->and($owned)->not->toContain(SKANDI_ID);

    // The row for a character that is new to the player is complete the first time it is used
    $data = $player->characterDataForCharacter(Characters::Skandi);
    expect([$data->level, $data->experience, $data->prestige_level])->toBe([1, 0, 0]);
});

test('the migration can run twice and keeps what an import brought', function () {
    (require database_path(SKANDI_MIGRATION))->up();
    CatalogItem::whereKey(SKANDI_ID)->update(['purchasable' => true]);
    $count = fn () => [DB::table('catalog_items')->count(), DB::table('catalog_item_meta_gameplay_tags')->count(), DB::table('catalog_prestige_rewards')->count(), DB::table('catalog_item_player_data')->count()];
    $before = $count();

    (require database_path(SKANDI_MIGRATION))->up();

    expect($count())->toBe($before)
        ->and(CatalogItem::find(SKANDI_ID)->purchasable)->toBeTrue();
});

test('the migration can be taken back', function () {
    $player = skandiPlayer();
    (require database_path(SKANDI_MIGRATION))->up();
    $player->forceFill(['last_runner' => 'Skandi'])->save();

    (require database_path(SKANDI_MIGRATION))->down();

    expect(CatalogItem::whereIn('id', [SKANDI_ID, ...skandiOutfit()])->exists())->toBeFalse()
        ->and(DB::table('catalog_item_meta_gameplay_tags')->where('gameplay_tag', 'Runner.Skandi')->exists())->toBeFalse()
        ->and($player->fresh()->last_runner)->toBe(Runner::Smoke);
});
