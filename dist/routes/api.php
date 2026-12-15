<?php

use App\Http\Controllers\Api\CrashReportController;
use App\Http\Controllers\Api\DiscordJoinController;
use App\Http\Controllers\Api\LauncherReleaseController;
use App\Http\Controllers\Api\PatchController;
use App\Http\Controllers\Api\StatisticsController;
use App\Http\Middleware\VerifyLauncherPublishToken;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::prefix('v1')->group(function () {
    Route::get('patch/files', [PatchController::class, 'getGameFileList']);
    Route::get('patch/{patchlineName}/files', [PatchController::class, 'getGameFileList']);

    Route::get('patch/mods', [PatchController::class, 'getGameModFileList']);
    Route::get('patch/{patchlineName}/mods', [PatchController::class, 'getGameModFileList']);

    Route::get('launcher-version', [StatisticsController::class, 'getLauncherVersion']);
    Route::get('launcher-message', [StatisticsController::class, 'getLauncherMessage']);

    Route::post('launcher/releases', [LauncherReleaseController::class, 'store'])
        ->middleware(VerifyLauncherPublishToken::class)
        ->name('api.launcher.release.store');

    // Discord party invites (game client proxy): joiner asks, host polls and sends a Steam lobby invite
    Route::post('discord-join/request', [DiscordJoinController::class, 'request'])
        ->middleware('throttle:20,1')
        ->name('api.discord-join.request');
    Route::get('discord-join/pending', [DiscordJoinController::class, 'pending'])
        ->middleware('throttle:60,1')
        ->name('api.discord-join.pending');

    // Game crash reporter (CrashReportClient.exe): crash summary with a link to the BugSplat report
    Route::post('crash-report', [CrashReportController::class, 'store'])
        ->middleware('throttle:crash-report')
        ->name('api.crash-report.store');
});

Route::get('online-players', [StatisticsController::class, 'getOnlinePlayers'])
    ->name('api.online-players');

Route::get('match-bonuses', [StatisticsController::class, 'getMatchBonuses'])
    ->name('api.match-bonuses');

Route::fallback(function () {
    return response('route not found', 404);
})->middleware('api.session');
