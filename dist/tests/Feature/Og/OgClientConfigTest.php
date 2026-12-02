<?php

use App\Enums\Game\GameClient;
use App\Http\Controllers\Api\Catalog\CatalogController;
use App\Http\Controllers\Api\VersionController;
use App\Http\Responses\Api\Matchmaking\MatchData;
use Illuminate\Support\Facades\Storage;

it('defaults to the Bloodharvest client', function () {
    config(['game.client' => null]);

    expect(GameClient::current())->toBe(GameClient::Bloodharvest)
        ->and(CatalogController::catalogPath())->toBe('/catalog/catalog.json')
        ->and((new MatchData())->category)->toBe('Steam-te-18f25613-36778-ue4-374f864b')
        ->and(json_decode((new VersionController())->getLatestClientData(), true))
        ->toBe(['LatestSupportedVersion' => 'te-18f25613-36778-ue4-374f864b']);
});

it('uses the OG build string and catalog when GAME_CLIENT=og', function () {
    config(['game.client' => 'og', 'game.og.latest_client_version' => 'te-og-test']);

    expect(GameClient::isOg())->toBeTrue()
        ->and(CatalogController::catalogPath())->toBe(config('game.og.catalog_path'))
        ->and((new MatchData())->category)->toBe('Steam-te-og-test')
        ->and(json_decode((new VersionController())->getLatestClientData(), true))
        ->toBe(['LatestSupportedVersion' => 'te-og-test']);
});

it('ships an OG catalog with only the fields the OG client knows', function () {
    $catalog = json_decode(Storage::disk('local')->get(config('game.og.catalog_path')), true)['result'];

    expect($catalog)->toHaveCount(515)
        ->and(array_keys($catalog[0]))->toBe([
            'id', 'displayName', 'purchasable', 'consumable', 'isWeapon', 'initialQuantity',
            'defaultCost', 'eventCostList', 'metaData', 'faction', 'customizationGameplayTagByFaction', 'gender',
        ])
        ->and(array_keys($catalog[0]['metaData']))->toBe([
            'gameplayTags', 'bundleItems', 'rewardBundleItems', 'bundlePartOf', 'bundleDiscountPercent', 'minPlayerLevel', 'origin',
        ]);

    foreach ($catalog as $item) {
        foreach ($item['defaultCost'] as $cost)
            expect($cost['currencyId'])->toBe(config('game.og.currency_id'));
    }
});
