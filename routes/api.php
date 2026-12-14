<?php

use App\Shared\Http\Controllers\Api\V1\HealthController;
use App\Shared\Http\Controllers\Api\V1\ReadinessController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::get('health', HealthController::class)->name('health');
    // Dependency readiness; throttled because each call touches DB, cache and disks.
    Route::get('health/ready', ReadinessController::class)->middleware('throttle:30,1')->name('health.ready');
});
