<?php

use Illuminate\Support\Facades\Route;
use Modules\Settings\Http\Controllers\Api\V1\AuthenticationSettingsController;

Route::prefix('admin/settings/authentication')->name('admin.settings.authentication.')
    ->middleware(['web', 'staff.auth'])
    ->group(function (): void {
        Route::get('', [AuthenticationSettingsController::class, 'show'])
            ->middleware('permission:settings.view,staff')->name('show');
        Route::patch('', [AuthenticationSettingsController::class, 'update'])
            ->middleware('permission:settings.manage,staff')->name('update');
    });
