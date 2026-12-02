<?php

use Illuminate\Support\Facades\Route;
use Modules\Audit\Http\Controllers\Api\V1\AuditExportController;
use Modules\Audit\Http\Controllers\Api\V1\AuditLogController;
use Modules\Audit\Http\Controllers\Api\V1\SensitiveAccessLogController;

/**
 * Read-only action and access logs (FR-ADM-12, UC-48). No route updates or
 * deletes a log record: INS-ROL-106 §2.2 forbids it even for administrators.
 * An export needs its own audit.export grant in addition to reading.
 */
Route::middleware(['web', 'staff.auth', 'permission:audit.view,staff'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('audit-logs', AuditLogController::class)->name('audit-logs.index');
    Route::get('audit-logs/export', [AuditExportController::class, 'auditLogs'])
        ->middleware('permission:audit.export,staff')->name('audit-logs.export');
    Route::get('sensitive-access-logs', SensitiveAccessLogController::class)->name('sensitive-access-logs.index');
    Route::get('sensitive-access-logs/export', [AuditExportController::class, 'accessLogs'])
        ->middleware('permission:audit.export,staff')->name('sensitive-access-logs.export');
});
