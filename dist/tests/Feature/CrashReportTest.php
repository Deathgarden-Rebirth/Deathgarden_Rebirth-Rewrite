<?php

use App\Enums\Auth\Permissions;
use App\Http\Controllers\Api\CrashReportController;
use App\Http\Controllers\Web\Admin\Tools\AdminToolController;
use App\Http\Controllers\Web\Admin\Tools\CrashReportsController;
use App\Models\Admin\CrashReport;
use Illuminate\Support\Facades\Route;

test('the crash reporter posts to the crash report controller', function () {
    $route = Route::getRoutes()->match(request()->create('/api/v1/crash-report', 'POST'));

    expect($route->getControllerClass())->toBe(CrashReportController::class)
        ->and($route->getActionMethod())->toBe('store');
});

test('crash reports are an admin tool behind their own permission', function () {
    expect(AdminToolController::getAllTools())->toContain(CrashReportsController::class)
        ->and(CrashReportsController::getNeededPermission())->toBe(Permissions::CRASH_REPORTS->value)
        ->and(Route::has(CrashReportsController::class))->toBeTrue();
});

test('the crash module skips Windows frames and the signature takes three frames', function () {
    $stack = 'KERNELBASE 0x00000000aa000000 + 1234 ntdll 0x00000000bb000000 + 99 '
        .'TheExit_BE 0x00000000d72b0000 + a847a6 TheExit_BE 0x00000000d72b0000 + 7325C4 '
        .'TheExit_BE 0x00000000d72b0000 + 38062d TheExit_BE 0x00000000d72b0000 + 1';

    expect(CrashReport::classify($stack))
        ->toBe(['TheExit_BE', 'TheExit_BE+a847a6 TheExit_BE+7325c4 TheExit_BE+38062d']);
});

test('a stack without frames has no signature', function () {
    expect(CrashReport::classify(''))->toBe([null, null])
        ->and(CrashReport::classify('ntdll 0x00000000d1730000 + c9c6c'))->toBe([null, null]);
});
