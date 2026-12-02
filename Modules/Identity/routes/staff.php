<?php

use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\Controllers\Api\V1\StaffAuthController;
use Modules\Identity\Http\Controllers\Api\V1\StaffCustomerController;

Route::prefix('admin/auth')->name('admin.auth.')->controller(StaffAuthController::class)->group(function (): void {
    Route::post('login', 'login')->name('login');
    Route::post('mfa/enroll', 'enroll')->name('mfa.enroll');
    Route::post('mfa/confirm', 'confirm')->name('mfa.confirm');
    Route::post('mfa/verify', 'verify')->name('mfa.verify');

    Route::middleware('staff.auth')->group(function (): void {
        Route::get('me', 'me')->name('me');
        Route::post('logout', 'logout')->name('logout');
        Route::post('password/change', 'changePassword')->name('password.change');
    });
});

/**
 * FR-ADM-15 AC-2 / UC-52 customer administration. A phone reveal needs both
 * read access to the customer record and the separate reveal grant (BR-34).
 */
Route::prefix('admin/customers')->name('admin.customers.')->middleware('staff.auth')->controller(StaffCustomerController::class)->group(function (): void {
    Route::get('', 'index')->middleware('permission:customers.view,staff')->name('index');
    Route::get('{customer}', 'show')->whereUuid('customer')->middleware('permission:customers.view,staff')->name('show');
    Route::post('{customer}/suspend', 'suspend')->whereUuid('customer')->middleware('permission:customers.suspend,staff')->name('suspend');
    Route::post('{customer}/reactivate', 'reactivate')->whereUuid('customer')->middleware('permission:customers.reactivate,staff')->name('reactivate');
    Route::post('{customer}/phone/reveal', 'revealPhone')->whereUuid('customer')
        ->middleware(['permission:customers.view,staff', 'permission:sensitive_data.reveal,staff'])->name('phone.reveal');
});
