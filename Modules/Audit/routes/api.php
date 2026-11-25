<?php

use Illuminate\Support\Facades\Route;
use Modules\Audit\Http\Controllers\Api\V1\AuditLogController;

Route::middleware(['web', 'staff.auth', 'permission:audit.view,staff'])
    ->get('admin/audit-logs', AuditLogController::class)
    ->name('admin.audit-logs.index');
