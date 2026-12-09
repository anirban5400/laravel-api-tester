<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Worxstream\ApiTester\AccessController;
use Worxstream\ApiTester\RequireTesterAccess;

$path = trim((string) config('api-tester.path'), '/');

if (config('api-tester.enabled') && preg_match('~^[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*$~D', $path)) {
    Route::middleware('web')->prefix($path)->name('api-tester.')->group(function (): void {
        Route::get('/', [AccessController::class, 'show'])->name('entry');
        Route::post('/unlock', [AccessController::class, 'unlock'])->name('unlock');
        Route::post('/lock', [AccessController::class, 'lock'])->name('lock');
        Route::get('/workbench', [AccessController::class, 'workbench'])
            ->middleware(RequireTesterAccess::class)->name('workbench');
    });
}
