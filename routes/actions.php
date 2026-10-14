<?php

use Illuminate\Support\Facades\Route;
use rias\scout\controllers\IndexController;

// Posted by the Scout Indices utility
Route::middleware(['auth', 'can:accessCp', 'can:utility:scout-indices'])->prefix('index')->group(function () {
    Route::post('flush', [IndexController::class, 'flush']);
    Route::post('import', [IndexController::class, 'import']);
    Route::post('refresh', [IndexController::class, 'refresh']);
    Route::post('update-settings', [IndexController::class, 'updateSettings']);
    Route::post('dump-settings', [IndexController::class, 'dumpSettings']);
});
