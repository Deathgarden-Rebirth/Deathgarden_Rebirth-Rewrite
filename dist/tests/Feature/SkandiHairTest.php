<?php

use App\Classes\Character\RunnerItemConfig\CharacterHair;
use App\Classes\Character\RunnerItemConfig\DeadfallHair;
use App\Classes\Character\RunnerItemConfig\SkandiHair;
use App\Console\Commands\GiveAllUsersDefaultItems;
use App\Enums\Game\Characters;
use App\Enums\Game\MetadataGroup;
use App\Helper\Uuid\UuidHelper;
use App\Http\Controllers\Api\Player\MetadataController;
use App\Http\Requests\Api\Player\UpdateMetadataGroupRequest;
use App\Models\Game\CatalogItem;
use App\Models\Game\CharacterData;
use App\Models\User\PlayerData;
use App\Models\User\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

const SKANDI_HAIR_MIGRATION = 'migrations/2027_01_02_130000_add_skandi_hair.php';

beforeEach(function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.url' => null, 'database.connections.sqlite.foreign_key_constraints' => true]);
    DB::purge('sqlite');

    foreach (glob(database_path('migrations/*.php')) as $file) {
        if (preg_match('/users_table|_to_user|_to_users|catalog|player_data|player_equippment|character_data|inventory|challenge|picked|prestige|currency|quitter|archived_player/', basename($file)) !== 1)
            continue;
        // Migrations that change data or indexes in a way only MySQL knows are not needed here
        try { (require $file)->up(); } catch (Throwable) {}
    }

    // An older catalog: everything but Skandi's hairstyles
    foreach (Characters::cases() as $character) {
        $config = $character->getCharacter()->getItemConfigClass();
        hairTestItems([$config::getCharacterId()->getHex()->toString(), ...$config::getAllItems(), ...$config::getDefaultCustomizations()]);
    }
    hairTestItems(DeadfallHair::all());
});

function hairTestItems(array $hexIds): void
{
    foreach (hairTestUuids($hexIds) as $id) {
        if (CatalogItem::whereKey($id)->exists())
            continue;

        (new CatalogItem())->forceFill([
            'id' => $id, 'display_name' => "Item $id", 'initial_quantity' => 0, 'consumable' => false, 'purchasable' => true, 'meta_min_player_level' => 0,
            'meta_min_character_level' => 0, 'meta_is_unbreakable_fullset' => false, 'meta_origin' => 'None', 'meta_quality' => 'Basic', 'meta_group_type' => '',
        ])->save();
    }
}

function hairTestUuids(array $hexIds): array
{
    return UuidHelper::convertFromHexToUuidCollecton($hexIds, true)->values()->all();
}

function hairTestPlayer(): PlayerData
{
    $user = new User();
    $user->forceFill(['id' => (string) Str::uuid(), 'steam_id' => random_int(1, PHP_INT_MAX), 'last_known_username' => 'Tester', 'source' => 'steam'])->save();
    Auth::login($user);

    return $user->playerData();
}

function runHairMigration(): void
{
    (require database_path(SKANDI_HAIR_MIGRATION))->up();
}

/** @return string[] the hair that is equipped, style first */
function equippedHair(PlayerData $player, Characters $character): array
{
    $equipped = UuidHelper::convertFromUuidToHexCollection($player->characterDataForCharacter($character)->equipment()->allRelatedIds())
        ->map(fn ($hexId) => strtoupper($hexId))->all();

    return [
        ...array_values(array_intersect($equipped, [...DeadfallHair::STYLES, ...SkandiHair::STYLES])),
        ...array_values(array_intersect($equipped, CharacterHair::COLORS)),
    ];
}

/** Sends the equipment like the game does, with the character's outfit */
function sendEquipment(PlayerData $player, Characters $character, array $hair): void
{
    $config = $character->getCharacter()->getItemConfigClass();
    $request = new UpdateMetadataGroupRequest();
    $request->group = MetadataGroup::from($character->getgroup()->value);
    $request->playerId = $player->user_id;
    $request->metadata = [
        'equipment' => [...array_slice($config::getDefaultEquipment(), 0, 4), ...$hair],
        'equippedPerks' => $config::getDefaultEquippedPerks(),
        'equippedWeapons' => $config::getDefaultEquippedWeapons(),
        'pickedChallenges' => [],
    ];
    (new ReflectionMethod(MetadataController::class, 'handleUpdateCharacterMetadata'))->invokeArgs(new MetadataController(), [&$request]);
}

test('the migration adds her hairstyles and gives them to every player', function () {
    $player = hairTestPlayer();
    $player->inventory()->detach();

    runHairMigration();

    $owned = $player->inventory()->allRelatedIds()->map(fn ($id) => (string) $id)->all();
    expect(array_diff(hairTestUuids(SkandiHair::all()), $owned))->toBe([]);

    foreach (hairTestUuids(SkandiHair::STYLES) as $id) {
        $item = CatalogItem::findOrFail($id);
        expect($item->getGameplayTags())->toEqualCanonicalizing(['Customization.RN.Section.Hair', 'Runner.Skandi'])
            ->and($item->purchasable)->toBeFalse()
            ->and($item->isForSale())->toBeFalse();
    }
    foreach (hairTestUuids(SkandiHair::COLORS) as $id)
        expect(CatalogItem::findOrFail($id)->getGameplayTags())->toContain('Runner.Skandi');
});

test('the migration can run twice, keeps what an import brought and can be taken back', function () {
    hairTestPlayer();
    runHairMigration();
    [$bob] = hairTestUuids([SkandiHair::STYLES[1]]);
    CatalogItem::whereKey($bob)->update(['display_name' => 'Imported']);
    $count = fn () => [DB::table('catalog_items')->count(), DB::table('catalog_item_meta_gameplay_tags')->count(), DB::table('catalog_item_player_data')->count()];
    $before = $count();

    runHairMigration();
    expect($count())->toBe($before)
        ->and(CatalogItem::find($bob)->display_name)->toBe('Imported');

    (require database_path(SKANDI_HAIR_MIGRATION))->down();
    expect(CatalogItem::whereIn('id', hairTestUuids(SkandiHair::STYLES))->exists())->toBeFalse()
        ->and(CatalogItem::whereIn('id', hairTestUuids(SkandiHair::COLORS))->count())->toBe(7)
        ->and(DB::table('catalog_item_meta_gameplay_tags')->where('gameplay_tag', 'Runner.Skandi')->exists())->toBeFalse();
});

test('a new player owns all hair and each character wears its own default', function () {
    runHairMigration();
    $player = hairTestPlayer();
    CharacterData::grantHair($player);

    $owned = $player->inventory()->allRelatedIds()->map(fn ($id) => (string) $id)->all();
    expect(array_diff(hairTestUuids(CharacterHair::ofEveryone()), $owned))->toBe([])
        ->and(array_diff(CharacterHair::ofEveryone(), GiveAllUsersDefaultItems::defaultItems()))->toBe([]);

    foreach ([Characters::Skandi, Characters::Runner] as $character)
        $player->characterDataForCharacter($character)->validateEquippedItems();

    expect(equippedHair($player, Characters::Skandi))->toBe([SkandiHair::DEFAULT_STYLE, SkandiHair::DEFAULT_COLOR])
        ->and(equippedHair($player, Characters::Runner))->toBe([DeadfallHair::DEFAULT_STYLE, DeadfallHair::DEFAULT_COLOR])
        ->and(equippedHair($player, Characters::Smoke))->toBe([]);
});

test('her hair and Deadfalls do not touch each other', function () {
    runHairMigration();
    $player = hairTestPlayer();
    [$bob, $red, $black] = [SkandiHair::STYLES[1], SkandiHair::COLORS[5], SkandiHair::COLORS[1]];

    sendEquipment($player, Characters::Runner, [DeadfallHair::STYLES[5], $black]);
    sendEquipment($player, Characters::Skandi, [$bob, $red]);
    expect(equippedHair($player, Characters::Skandi))->toBe([$bob, $red])
        ->and(equippedHair($player, Characters::Runner))->toBe([DeadfallHair::STYLES[5], $black]);

    // A hairstyle of the other character is not accepted, neither from the client nor in the database
    sendEquipment($player, Characters::Skandi, [DeadfallHair::STYLES[0]]);
    sendEquipment($player, Characters::Runner, [SkandiHair::STYLES[3]]);
    $player->characterDataForCharacter(Characters::Skandi)->equipment()->attach(hairTestUuids([DeadfallHair::STYLES[2]]));
    $player->characterDataForCharacter(Characters::Skandi)->validateEquippedItems();
    expect(equippedHair($player, Characters::Skandi))->toBe([$bob, $red])
        ->and(equippedHair($player, Characters::Runner))->toBe([DeadfallHair::STYLES[5], $black]);
});

test('a client that sends no hair keeps what is equipped', function () {
    runHairMigration();
    $player = hairTestPlayer();

    sendEquipment($player, Characters::Skandi, []);
    expect(equippedHair($player, Characters::Skandi))->toBe([SkandiHair::DEFAULT_STYLE, SkandiHair::DEFAULT_COLOR]);

    sendEquipment($player, Characters::Skandi, [SkandiHair::STYLES[4]]);
    sendEquipment($player, Characters::Skandi, [SkandiHair::COLORS[6]]);
    sendEquipment($player, Characters::Skandi, []);
    expect(equippedHair($player, Characters::Skandi))->toBe([SkandiHair::STYLES[4], SkandiHair::COLORS[6]]);
});

test('a catalog without her hairstyles does not break the login or an update', function () {
    $player = hairTestPlayer();
    CharacterData::grantHair($player);

    $player->characterDataForCharacter(Characters::Skandi)->validateEquippedItems();
    sendEquipment($player, Characters::Skandi, [SkandiHair::STYLES[1], SkandiHair::COLORS[5]]);

    expect(equippedHair($player, Characters::Skandi))->toBe([SkandiHair::COLORS[5]]);
});
