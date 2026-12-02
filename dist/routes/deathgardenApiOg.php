<?php

/*
|--------------------------------------------------------------------------
| Game API routes for the original Deathgarden client (GAME_CLIENT=og)
|--------------------------------------------------------------------------
|
| Loaded instead of deathgardenApi.php when the deployment runs as the OG backend.
| See docs/og-compat-report.md for the evidence behind every route.
| Every request on these routes is logged to the "og_requests" log channel.
|
*/

use App\Http\Controllers\Api\Auth\SteamAuthController;
use App\Http\Controllers\Api\Eula\EulaConsentController;
use App\Http\Controllers\Api\Matchmaking\MatchmakingController;
use App\Http\Controllers\Api\ModerationController;
use App\Http\Controllers\Api\Og\OgChallengeController;
use App\Http\Controllers\Api\Og\OgProgressionController;
use App\Http\Controllers\Api\Og\OgShopController;
use App\Http\Controllers\Api\Player\ChallengeController;
use App\Http\Controllers\Api\Player\InboxController;
use App\Http\Controllers\Api\Player\PlayerController;
use App\Http\Controllers\Api\VersionController;
use App\Http\Middleware\LogGameRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('auth/provider/steam/login', [SteamAuthController::class, 'login']);

    Route::get('healthcheck', [VersionController::class, 'healthcheck'])
        ->name(VersionController::ROUTE_HEALTHCHECK);
    Route::get('config/VER_LATEST_CLIENT_DATA', [VersionController::class, 'getLatestClientData'])
        ->name(VersionController::ROUTE_LATEST_CLIENT_DATA);
    Route::get('config/MATCH_MAKING_REGIONS/raw', [MatchmakingController::class, 'getRegions']);
    Route::get('utils/contentVersion/latest/{version}', [VersionController::class, 'getLatestContentVersion'])
        ->name(VersionController::ROUTE_LATEST_CONTENT_VERSION);
    Route::get('services/tex', [VersionController::class, 'tex'])
        ->name(VersionController::ROUTE_TEX);

    Route::middleware('api.auth')->group(function () {
        Route::get('consent/eula2', [EulaConsentController::class, 'get'])->name(EulaConsentController::class);
        Route::put('consent/eula2', [EulaConsentController::class, 'put'])->name(EulaConsentController::class);

        Route::get('players/ban/status', [PlayerController::class, 'getBanStatus']);

        Route::get('messages/count', [InboxController::class, 'count']);
        Route::get('messages/list', [InboxController::class, 'list']);
        Route::post('messages/claim', [InboxController::class, 'claimMessage']);
        Route::delete('messages/list', [InboxController::class, 'deleteMultiple']);
        Route::post('messages/v2/markAs', [InboxController::class, 'markMessages']);

        Route::post('extensions/progression/initOrGetGroups', [OgProgressionController::class, 'initOrGetGroups']);
        Route::post('extensions/progression/updateMetadataGroup', [OgProgressionController::class, 'updateMetadataGroup']);
        Route::post('extensions/progression/getMetadataGroup', [OgProgressionController::class, 'getMetadataGroup']);

        // Timed challenges are generated like on Bloodharvest; their blueprints are unverified for OG.
        Route::post('extensions/challenges/getChallenges', [ChallengeController::class, 'getChallenges']);
        Route::post('extensions/challenges/getChallengeProgressionBatch', [OgChallengeController::class, 'getChallengeProgressionBatch']);
        Route::post('extensions/challenges/getChallengeProgression', [OgChallengeController::class, 'getChallengeProgression']);
        Route::post('extensions/challenges/saveChallengeProgression', [OgChallengeController::class, 'saveChallengeProgression']);
        Route::post('extensions/challenges/completeChallengeProgression', [OgChallengeController::class, 'completeChallengeProgression']);
        Route::post('extensions/challenges/resetChallengeProgression', [OgChallengeController::class, 'resetChallengeProgression']);
        Route::post('extensions/challenges/claimChallengeRewards', [OgChallengeController::class, 'claimChallengeRewards']);

        Route::get('wallet/currencies', [OgShopController::class, 'getCurrencies']);
        Route::post('extensions/purchase/item', [OgShopController::class, 'purchaseItem']);
        Route::post('extensions/purchase/set', [OgShopController::class, 'purchaseSet']);

        Route::get('inventories', [PlayerController::class, 'getInventory']);
        Route::post('extensions/inventory/unlockSpecialItems', [PlayerController::class, 'unlockSpecialItems']);

        // OG ends a match with endOfMatchBis {players, dominantFaction, matchId} (builder at 0x140966c80),
        // the same keys the Bloodharvest endOfMatch handler expects.
        Route::post('extensions/progression/endOfMatchBis', [MatchmakingController::class, 'endOfMatch']);
        // OG also still has endOfMatch {players, winnerFaction, matchId}, but no code reference to it was found.
        // There is no playerEndOfMatch in OG; how it reports per-player rewards is unverified and is
        // caught and logged by the fallback route below until a live log shows the call.

        Route::post('queue', [MatchmakingController::class, 'queue']);
        Route::get('match/{matchId}', [MatchmakingController::class, 'matchInfo']);
        Route::post('match/{matchId}/register', [MatchmakingController::class, 'register']);
        Route::put('match/{matchId}/Close', [MatchmakingController::class, 'close']);
        Route::put('match/{matchId}/Kill', [MatchmakingController::class, 'kill']);
        Route::put('match/{matchId}/Quit', [MatchmakingController::class, 'quit']);
        Route::delete('match/{match}/user/{user}', [MatchmakingController::class, 'deleteUserFromMatch']);

        Route::post('feedback', [ModerationController::class, 'playerReport']);
    });

    Route::post('gameDataAnalytics/batch', fn () => response('', 200));
    Route::post('gameDataAnalytics', fn () => response('', 200));
    // OG-only SDK path (string present in the OG exe only); stubbed until a live log shows its use.
    Route::get('gameDataAnalytics/eventTypes', fn () => response('[]', 200));
});

// Anything the OG client calls that has no route yet: log it (with body) so it can be implemented.
Route::fallback(function (Request $request) {
    LogGameRequest::log($request, config('game.og.fallback_status'), '[UNHANDLED]');

    return response('route not found', config('game.og.fallback_status'));
});
