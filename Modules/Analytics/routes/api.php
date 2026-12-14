<?php

use Illuminate\Support\Facades\Route;
use Modules\Analytics\Http\Controllers\Api\V1\MetricsController;

/** M16 Analytics, D1 (FR-ADM-10). Payment and investment metrics are D2/D3. */
Route::prefix('admin/metrics')->name('admin.metrics.')->middleware(['web', 'staff.auth'])->group(function (): void {
    Route::get('', [MetricsController::class, 'show'])->middleware('permission:analytics.view,staff')->name('show');
    Route::get('export', [MetricsController::class, 'export'])->middleware('permission:analytics.export,staff')->name('export');
});
