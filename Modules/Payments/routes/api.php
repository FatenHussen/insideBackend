<?php

use Illuminate\Support\Facades\Route;
use Modules\Payments\Http\Controllers\Api\V1\CustomerPaymentController;
use Modules\Payments\Http\Controllers\Api\V1\PaymentCallbackController;
use Modules\Payments\Http\Controllers\Api\V1\StaffPaymentController;

/**
 * M11 Payments, D2 (FR-PAY-01..04, FR-OFC-07, FR-LST-09, FR-ADM-13). Built but
 * closed until the D2 gate opens (config inside.features.payments). No method
 * has a gateway driver yet (GAP-012), so checkout answers 503 until one does.
 */
Route::post('payments/callbacks/{method}', [PaymentCallbackController::class, 'handle'])
    ->where('method', '[a-z_]+')->middleware(['feature:payments', 'throttle:120,1'])->name('payments.callbacks');

Route::prefix('mobile/payments')->name('mobile.payments.')->middleware(['feature:payments', 'auth:sanctum', 'customer.auth'])
    ->controller(CustomerPaymentController::class)->group(function (): void {
        Route::get('methods', 'methods')->name('methods');
        Route::get('featuring-options', 'featuringOptions')->name('featuring-options');
        Route::post('subscription-checkout', 'subscriptionCheckout')->name('subscription-checkout');
        Route::post('featuring-checkout', 'featuringCheckout')->name('featuring-checkout');
        // FR-OFC-09 / UC-28 (D3): the office's promoted placement, behind its own gate.
        Route::get('promotion-options', 'promotionOptions')->middleware('feature:paid_promotions')->name('promotion-options');
        Route::get('promotion-quote', 'promotionQuote')->middleware('feature:paid_promotions')->name('promotion-quote');
        Route::post('promotion-checkout', 'promotionCheckout')->middleware('feature:paid_promotions')->name('promotion-checkout');
        Route::get('', 'index')->name('index');
        Route::get('{payment}', 'show')->whereUuid('payment')->name('show');
        Route::get('{payment}/receipt', 'receipt')->whereUuid('payment')->name('receipt');
        Route::post('{payment}/cancel', 'cancel')->whereUuid('payment')->name('cancel');
    });

Route::prefix('admin/payments')->name('admin.payments.')->middleware(['feature:payments', 'staff.auth'])
    ->controller(StaffPaymentController::class)->group(function (): void {
        Route::get('', 'index')->middleware('permission:payments.view,staff')->name('index');
        Route::get('export', 'export')->middleware('permission:payments.export,staff')->name('export');
        Route::get('settings', 'settings')->middleware('permission:payments.view,staff')->name('settings.show');
        Route::put('settings', 'updateSettings')->middleware('permission:payments.manage,staff')->name('settings.update');
        Route::get('{payment}', 'show')->whereUuid('payment')->middleware('permission:payments.view,staff')->name('show');
        Route::post('{payment}/reconcile', 'reconcile')->whereUuid('payment')->middleware('permission:payments.reconcile,staff')->name('reconcile');
        Route::post('{payment}/fulfil', 'fulfil')->whereUuid('payment')->middleware('permission:payments.reconcile,staff')->name('fulfil');
    });

Route::get('admin/account-transactions', [StaffPaymentController::class, 'transactions'])
    ->middleware(['feature:payments', 'staff.auth', 'permission:payments.view,staff'])->name('admin.account-transactions.index');
