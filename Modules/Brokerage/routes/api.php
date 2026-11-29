<?php

use Illuminate\Support\Facades\Route;
use Modules\Brokerage\Http\Controllers\Api\V1\BrokerageTermsController;

/**
 * M09 Brokerage, D1 terms slice (FR-ADM-11, UC-17/UC-47).
 *
 * Inquiries, follow-up, deals and commissions are later stage-7 work and have
 * no placeholder routes here.
 */
Route::get('public/brokerage-terms/current', [BrokerageTermsController::class, 'publicCurrent'])->name('public.brokerage-terms.current');

Route::prefix('mobile/brokerage-terms')->name('mobile.brokerage-terms.')->middleware(['auth:sanctum', 'customer.auth'])->group(function (): void {
    Route::get('me', [BrokerageTermsController::class, 'myConsent'])->name('me');
    Route::post('accept', [BrokerageTermsController::class, 'accept'])->name('accept');
});

Route::prefix('admin/brokerage-terms')->name('admin.brokerage-terms.')->middleware(['web', 'staff.auth'])->group(function (): void {
    Route::get('', [BrokerageTermsController::class, 'adminIndex'])->middleware('permission:brokerage_terms.view,staff')->name('index');
    Route::post('', [BrokerageTermsController::class, 'store'])->middleware('permission:brokerage_terms.manage,staff')->name('store');
    Route::get('{version}', [BrokerageTermsController::class, 'adminShow'])->whereUuid('version')->middleware('permission:brokerage_terms.view,staff')->name('show');
    Route::patch('{version}', [BrokerageTermsController::class, 'update'])->whereUuid('version')->middleware('permission:brokerage_terms.manage,staff')->name('update');
    Route::delete('{version}', [BrokerageTermsController::class, 'destroy'])->whereUuid('version')->middleware('permission:brokerage_terms.manage,staff')->name('destroy');
    Route::post('{version}/publish', [BrokerageTermsController::class, 'publish'])->whereUuid('version')->middleware('permission:brokerage_terms.publish,staff')->name('publish');
    Route::get('{version}/consents', [BrokerageTermsController::class, 'consents'])->whereUuid('version')->middleware('permission:brokerage_terms.view,staff')->name('consents');
});
