<?php

use App\Enums\Auth\Permissions;
use App\Http\Controllers\Api\AnalyticsController;
use App\Http\Controllers\Web\Admin\Tools\AdminToolController;
use App\Http\Controllers\Web\Admin\Tools\MatchAnalyticsController;
use Illuminate\Support\Facades\Route;

test('the game analytics endpoints are handled by the analytics controller', function (string $uri, string $method) {
    $route = Route::getRoutes()->match(request()->create('/api/v1/'.$uri, 'POST'));

    expect($route->getControllerClass())->toBe(AnalyticsController::class)
        ->and($route->getActionMethod())->toBe($method);
})->with([
    ['gameDataAnalytics/batch', 'batch'],
    ['gameDataAnalytics', 'single'],
]);

test('match analytics is an admin tool behind its own permission', function () {
    expect(AdminToolController::getAllTools())->toContain(MatchAnalyticsController::class)
        ->and(MatchAnalyticsController::getNeededPermission())->toBe(Permissions::MATCH_ANALYTICS->value)
        ->and(Route::has(MatchAnalyticsController::class))->toBeTrue()
        ->and(Route::has('match-analytics.heatmap'))->toBeTrue();
});
