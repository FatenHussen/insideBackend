<?php

use Illuminate\Support\Facades\Route;
use Modules\Settings\Http\Controllers\Api\V1\AuthenticationSettingsController;
use Modules\Settings\Http\Controllers\Api\V1\ExchangeRateController;

Route::prefix('admin/settings/authentication')->name('admin.settings.authentication.')
    ->middleware(['web', 'staff.auth'])
    ->group(function (): void {
        Route::get('', [AuthenticationSettingsController::class, 'show'])
            ->middleware('permission:settings.view,staff')->name('show');
        Route::patch('', [AuthenticationSettingsController::class, 'update'])
            ->middleware('permission:settings.manage,staff')->name('update');
    });

Route::prefix('admin/settings/exchange-rates')->name('admin.settings.exchange-rates.')
    ->middleware(['web', 'staff.auth'])->group(function (): void {
        Route::get('', [ExchangeRateController::class, 'index'])->middleware('permission:exchange_rates.view,staff')->name('index');
        Route::post('', [ExchangeRateController::class, 'store'])->middleware('permission:exchange_rates.manage,staff')->name('store');
    });
