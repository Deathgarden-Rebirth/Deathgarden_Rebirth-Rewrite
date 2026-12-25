<?php

use App\Http\Controllers\Api\Catalog\CatalogController;
use App\Http\Controllers\Web\Admin\DashboardController;
use App\Http\Controllers\Web\Admin\Tools\ChatMessageController;
use App\Http\Controllers\Web\Admin\Tools\CrashReportsController;
use App\Http\Controllers\Web\Admin\Tools\FileManagerController;
use App\Http\Controllers\Web\Admin\Tools\GameEventsController;
use App\Http\Controllers\Web\Admin\Tools\GameNewsController;
use App\Http\Controllers\Web\Admin\Tools\InboxMailerController;
use App\Http\Controllers\Web\Admin\Tools\LauncherController;
use App\Http\Controllers\Web\Admin\Tools\LogViewerController;
use App\Http\Controllers\Web\Admin\Tools\MatchAnalyticsController;
use App\Http\Controllers\Web\Admin\Tools\MatchConfigurationController;
use App\Http\Controllers\Web\Admin\Tools\PlayerReportsController;
use App\Http\Controllers\Web\Admin\Tools\ProfanityTermsController;
use App\Http\Controllers\Web\Admin\Tools\UsersController;
use App\Http\Controllers\Web\Admin\Tools\VersioningController;
use App\Models\Admin\LauncherRelease;

Route::redirect('', 'admin/dashboard');
Route::redirect('logs', 'log-viewer')->name(LogViewerController::class);

Route::get('dashboard', [DashboardController::class, 'dashboard'])->name('admin.dashboard');

Route::redirect('file-manager', 'file-manager.index')->name(FileManagerController::class);
Route::post('file-manager/uploads', [FileManagerController::class, 'startUpload'])->name('file-manager.uploads.start');
Route::put('file-manager/uploads/{upload}', [FileManagerController::class, 'uploadChunk'])->whereUuid('upload')->name('file-manager.uploads.chunk');
Route::resource('file-manager', FileManagerController::class)->except(['edit', 'create', 'show']);

Route::get('gamenews', [GameNewsController::class, 'index'])->name(GameNewsController::class);
Route::post('gamenews/create', [GameNewsController::class, 'create'])->name('gamenews.create');
Route::post('gamenews/{news}/duplicate', [GameNewsController::class, 'duplicate'])->name('gamenews.duplicate');
Route::post('gamenews/{news}', [GameNewsController::class, 'submit'])->name('gamenews.post');

Route::get('users', [UsersController::class, 'index'])->name(UsersController::class);
Route::post('user/{user}/edit', [UsersController::class, 'edit'])->name('user.edit');
Route::post('user/{user}/reset', [UsersController::class, 'reset'])->name('user.reset');
Route::post('user/{user}/role', [UsersController::class, 'setRole'])->name('user.role');
Route::get('user/{user}/bans', [UsersController::class, 'bans'])->name('user.bans');
Route::post('user/{user}/ban/{ban}', [UsersController::class, 'banPost'])->name('user.ban.post');
Route::get('user/{user}/ban/create', [UsersController::class, 'createBan'])->name('user.ban.create');
Route::get('user/{user}', [UsersController::class, 'details'])->name('user.details');
Route::get('usersDropdown', [UsersController::class, 'getUsersForDropdown'])->name('users.dropdown');

Route::get('user/{user}/inbox', [UsersController::class, 'inbox'])->name('user.inbox');
Route::post('user/{user}/inboxMessage/{message}', [UsersController::class, 'inboxMessagePost'])->name('user.inboxMessage.edit');
Route::get('catalog-items', [CatalogController::class, 'catalogItemDropdown'])->name('catalog.dropdown');

Route::get('mailer', [InboxMailerController::class, 'index'])->name(InboxMailerController::class);
Route::post('mailer', [InboxMailerController::class, 'send'])->name('mailer.send');

Route::get('chat-filter', [ChatMessageController::class, 'index'])->name(ChatMessageController::class);
Route::post('chat-filter/handle-message/{message}', [ChatMessageController::class, 'handleMessage'])->name('chat-filter.handle');
Route::post('chat-filter/reopen-message/{message}', [ChatMessageController::class, 'reopenMessage'])->name('chat-filter.reopen');
Route::post('chat-filter/unmute/{chatMute}', [ChatMessageController::class, 'unmute'])->name('chat-filter.unmute');
Route::post('chat-filter/case/{case}/handle', [ChatMessageController::class, 'handleCase'])->name('chat-filter.case.handle');
Route::post('chat-filter/case/{case}/reopen', [ChatMessageController::class, 'reopenCase'])->name('chat-filter.case.reopen');

Route::get('profanity-terms', [ProfanityTermsController::class, 'index'])->name(ProfanityTermsController::class);
Route::post('profanity-terms', [ProfanityTermsController::class, 'store'])->name('profanity-terms.store');
Route::post('profanity-terms/import', [ProfanityTermsController::class, 'import'])->name('profanity-terms.import');
Route::post('profanity-terms/{profanityTerm}', [ProfanityTermsController::class, 'update'])->name('profanity-terms.update');
Route::post('profanity-terms/{profanityTerm}/toggle', [ProfanityTermsController::class, 'toggle'])->name('profanity-terms.toggle');
Route::post('profanity-terms/{profanityTerm}/delete', [ProfanityTermsController::class, 'destroy'])->name('profanity-terms.delete');

Route::get('reports', [PlayerReportsController::class, 'index'])->name(PlayerReportsController::class);
Route::post('reports/handle-report/{report}', [PlayerReportsController::class, 'handleReport'])->name('reports.handle');
Route::post('reports/reopen-report/{report}', [PlayerReportsController::class, 'reopenReport'])->name('reports.reopen');

Route::get('crash-reports', [CrashReportsController::class, 'index'])->name(CrashReportsController::class);

Route::bind('launcherRelease', fn (string $version) => LauncherRelease::findOrFail($version));

Route::get('launcher', [LauncherController::class, 'index'])->name(LauncherController::class);
Route::post('launcher/message', [LauncherController::class, 'saveMessage'])->name('launcher.message.save');
Route::post('launcher/releases', [LauncherController::class, 'uploadRelease'])->name('launcher.release.upload');
Route::post('launcher/releases/{launcherRelease}/activate', [LauncherController::class, 'activateRelease'])->name('launcher.release.activate');
Route::delete('launcher/releases/{launcherRelease}', [LauncherController::class, 'destroyRelease'])->name('launcher.release.destroy');

Route::get('versioning', [VersioningController::class, 'index'])->name(VersioningController::class);
Route::post('versioning', [VersioningController::class, 'save'])->name('versioning.save');

Route::get('match-configuration', [MatchConfigurationController::class, 'index'])->name(MatchConfigurationController::class);
Route::post('match-configuration/event', [MatchConfigurationController::class, 'saveEvent'])->name('match-configuration.save.event');
Route::post('match-configuration/event/end', [MatchConfigurationController::class, 'endEvent'])->name('match-configuration.end.event');
Route::post('match-configuration/seasonal-event', [MatchConfigurationController::class, 'saveSeasonalEvent'])->name('match-configuration.save.seasonal-event');
Route::post('match-configuration/seasonal-event/end', [MatchConfigurationController::class, 'endSeasonalEvent'])->name('match-configuration.end.seasonal-event');
Route::post('match-configuration/matchmaking', [MatchConfigurationController::class, 'saveMatchmaking'])->name('match-configuration.save.matchmaking');
Route::post('match-configuration/map-vote', [MatchConfigurationController::class, 'saveMapVote'])->name('match-configuration.save.map-vote');
Route::post('match-configuration/maps', [MatchConfigurationController::class, 'saveMaps'])->name('match-configuration.save.maps');
Route::post('match-configuration/maps/sync', [MatchConfigurationController::class, 'syncMaps'])->name('match-configuration.sync.maps');

Route::get('events', [GameEventsController::class, 'index'])->name(GameEventsController::class);
Route::post('events', [GameEventsController::class, 'store'])->name('game-events.store');
Route::get('events/items', [GameEventsController::class, 'items'])->name('game-events.items');
Route::get('events/{event}', [GameEventsController::class, 'edit'])->name('game-events.edit');
Route::put('events/{event}', [GameEventsController::class, 'update'])->name('game-events.update');
Route::delete('events/{event}', [GameEventsController::class, 'destroy'])->name('game-events.destroy');
Route::post('events/{event}/duplicate', [GameEventsController::class, 'duplicate'])->name('game-events.duplicate');
Route::post('events/{event}/playtest', [GameEventsController::class, 'playtest'])->name('game-events.playtest');
Route::post('events/{event}/release', [GameEventsController::class, 'release'])->name('game-events.release');
Route::post('events/{event}/withdraw', [GameEventsController::class, 'withdraw'])->name('game-events.withdraw');
Route::post('events/{event}/end', [GameEventsController::class, 'end'])->name('game-events.end');

Route::get('match-analytics', [MatchAnalyticsController::class, 'index'])->name(MatchAnalyticsController::class);

Route::fallback(function () {
    return redirect(route('admin.dashboard'));
});
