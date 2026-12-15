<?php

use Illuminate\Support\Facades\Route;
use Modules\Settings\Http\Controllers\Api\V1\AuthenticationSettingsController;
use Modules\Settings\Http\Controllers\Api\V1\ExchangeRateController;
use Modules\Settings\Http\Controllers\Api\V1\PublicExchangeRateController;

Route::prefix('admin/settings/authentication')->name('admin.settings.authentication.')
    ->middleware(['staff.auth'])
    ->group(function (): void {
        Route::get('', [AuthenticationSettingsController::class, 'show'])
            ->middleware('permission:settings.view,staff')->name('show');
        Route::patch('', [AuthenticationSettingsController::class, 'update'])
            ->middleware('permission:settings.manage,staff')->name('update');
    });

Route::prefix('admin/settings/exchange-rates')->name('admin.settings.exchange-rates.')
    ->middleware(['staff.auth'])->group(function (): void {
        Route::get('', [ExchangeRateController::class, 'index'])->middleware('permission:exchange_rates.view,staff')->name('index');
        Route::post('', [ExchangeRateController::class, 'store'])->middleware('permission:exchange_rates.manage,staff')->name('store');
    });

/** Display-only rates in force, for the app's approximate prices. */
Route::get('public/exchange-rates/current', [PublicExchangeRateController::class, 'current'])
    ->middleware('throttle:60,1')->name('public.exchange-rates.current');
