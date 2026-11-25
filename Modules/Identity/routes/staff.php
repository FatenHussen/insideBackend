<?php

use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\Controllers\Api\V1\StaffAuthController;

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
