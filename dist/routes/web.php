<?php

use App\Http\Controllers\Api\Catalog\CatalogController;
use App\Http\Controllers\Api\Matchmaking\MatchmakingController;
use App\Http\Controllers\Api\PatchController;
use App\Http\Controllers\Web\CareerController;
use App\Http\Controllers\Web\Homepage\HomepageController;
use App\Http\Controllers\Web\LauncherFileController;
use App\Http\Controllers\Web\LoginController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/auth/redirect', [LoginController::class, 'redirect'])->name(LoginController::ROUTE_LOGIN);

Route::get('/auth/logout', function () {
    Auth::logout();

    return redirect('/');
})->name('logout');

Route::get('/auth/callback', [LoginController::class, 'callback'])->name(LoginController::ROUTE_CALLBACK);

Route::prefix('patch')->group(function () {
    Route::get('files/{hash}', [PatchController::class, 'getFile'])->name('patch.file');
    Route::get('{patchlineName}/files/{hash}', [PatchController::class, 'getFileWithPatchline']);
});

Route::get('{catalogVersion}/catalog', [CatalogController::class, 'getCatalog']);

Route::get('download', [HomepageController::class, 'download'])->name('download');
Route::get('download-launcher', [HomepageController::class, 'downloadLauncher'])->name('download.launcher');
Route::get('launcher/{fileName}', [LauncherFileController::class, 'show'])->name('launcher.file');
Route::get('patch-notes', [HomepageController::class, 'patchNotes'])->name('patch-notes');
Route::get('how-to-play', [HomepageController::class, 'howToPlay'])->name('how-to-play');
Route::get('known-issues', [HomepageController::class, 'knownIssues'])->name('known-issues');
Route::get('eula', [HomepageController::class, 'eula'])->name('eula');
Route::get('credits', [HomepageController::class, 'credits'])->name('credits');

// Career profiles: private unless the player agrees that others may view theirs
Route::get('players', [CareerController::class, 'index'])->middleware('throttle:60,1')->name('players.index');
Route::get('players/{user}', [CareerController::class, 'show'])->whereUuid('user')->name('players.show');
Route::middleware('auth')->group(function () {
    Route::get('career', [CareerController::class, 'mine'])->name('career.mine');
    Route::post('career/visibility', [CareerController::class, 'updateVisibility'])->name('career.visibility');
});
Route::get('/', [HomepageController::class, 'index'])->name('homepage');

Route::middleware('verify_migration_key')->get('/migrate-database', function () {
    Artisan::call('migrate --no-interaction');
    print Artisan::output();
    Artisan::call('db:seed');
    print Artisan::output();
    Artisan::call('optimize:clear');
    print Artisan::output();
    Artisan::call('vendor:publish --tag=log-viewer-assets --force');
    print Artisan::output();
});

