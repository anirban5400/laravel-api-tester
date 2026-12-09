<?php

declare(strict_types=1);

use Anirban5400\LaravelApiTester\AccessController;
use Illuminate\Support\Facades\Route;

$path = trim((string) config('api-tester.path'), '/');

if (config('api-tester.enabled') && preg_match('~^[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*$~D', $path)) {
    Route::middleware(['web', 'auth'])->name('api-tester.')->group(function () use ($path): void {
        Route::get($path, [AccessController::class, 'show'])->name('entry');
        Route::post($path, [AccessController::class, 'submit'])->name('submit');
    });
}
