<?php

use App\Http\Controllers\Api\StatisticsController;
use App\Http\Controllers\Web\CareerController;
use App\Models\User\User;
use Illuminate\Support\Facades\Route;

test('the career profile routes exist and are handled by the career controller', function (string $name, string $method) {
    expect(Route::has($name))->toBeTrue();

    $route = Route::getRoutes()->getByName($name);

    expect($route->getControllerClass())->toBe(CareerController::class)
        ->and($route->getActionMethod())->toBe($method);
})->with([
    ['players.index', 'index'],
    ['players.show', 'show'],
    ['career.mine', 'mine'],
    ['career.visibility', 'updateVisibility'],
]);

test('changing your own profile needs a login', function (string $name) {
    expect(Route::getRoutes()->getByName($name)->gatherMiddleware())->toContain('auth');
})->with(['career.mine', 'career.visibility']);

test('the player lookup and profiles can be opened without a login', function (string $name) {
    expect(Route::getRoutes()->getByName($name)->gatherMiddleware())->not->toContain('auth');
})->with(['players.index', 'players.show']);

test('profiles are private by default', function () {
    expect((new User)->hasPublicCareerProfile())->toBeFalse();
});

test('the online counts keep the order of the online-players response', function () {
    $reflection = new ReflectionMethod(StatisticsController::class, 'onlineCounts');

    expect($reflection->isStatic())->toBeTrue()
        ->and(array_map(fn (ReflectionParameter $p) => $p->getName(),
            (new ReflectionMethod(\App\Http\Responses\Api\Statistics\OnlinePlayersResponse::class, '__construct'))->getParameters()))
        ->toBe(['queuedRunners', 'queuedHunters', 'inGamePlayers', 'onlinePlayers']);
});
