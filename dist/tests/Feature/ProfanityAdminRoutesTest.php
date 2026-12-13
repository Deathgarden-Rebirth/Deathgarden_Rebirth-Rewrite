<?php

use App\Enums\Auth\Permissions;
use App\Http\Controllers\Web\Admin\Tools\AdminToolController;
use App\Http\Controllers\Web\Admin\Tools\ChatMessageController;
use App\Http\Controllers\Web\Admin\Tools\ProfanityTermsController;
use Illuminate\Support\Facades\Route;

test('the chat filter admin tools are behind the chat reports permission', function (string $tool) {
    expect(AdminToolController::getAllTools())->toContain($tool)
        ->and($tool::getNeededPermission())->toBe(Permissions::CHAT_REPORTS->value)
        ->and(Route::has($tool))->toBeTrue();
})->with([ChatMessageController::class, ProfanityTermsController::class]);

test('the profanity term routes exist', function (string $name) {
    expect(Route::has($name))->toBeTrue();
})->with([
    'chat-filter.handle', 'chat-filter.reopen',
    'profanity-terms.store', 'profanity-terms.import', 'profanity-terms.update', 'profanity-terms.toggle', 'profanity-terms.delete',
]);
