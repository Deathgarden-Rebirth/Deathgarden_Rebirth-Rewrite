<?php

use App\Http\Controllers\Api\Matchmaking\MatchmakingController;
use Illuminate\Support\Facades\Route;

/*
 * The game's file service (FileServiceApi): the host uploads the world it generated, the other players download it.
 * Not in web.php: the game sends no CSRF token, so the upload was refused there with 419.
 */
Route::post('file/{gameVersion}/{seed}/{mapName}', [MatchmakingController::class, 'seedFilePost']);
Route::get('file/{gameVersion}/{seed}/{mapName}', [MatchmakingController::class, 'seedFileGet']);
