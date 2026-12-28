<?php

use Illuminate\Support\Facades\Route;
use Modules\Identity\Http\Controllers\Api\V1\CustomerAuthController;

Route::controller(CustomerAuthController::class)->group(function (): void {
    Route::get('public/legal-documents', 'legalDocuments')->name('public.legal-documents');
    Route::get('public/support', 'support')->name('public.support');
    Route::prefix('mobile')->name('mobile.')->group(function (): void {
        Route::middleware('throttle:customer-auth')->group(function (): void {
            Route::post('auth/otp/request', 'requestOtp')->name('auth.otp.request');
            Route::post('auth/otp/verify', 'verify')->name('auth.otp.verify');
            Route::post('auth/register/otp/request', 'requestRegisterOtp')->name('auth.register.otp.request');
            Route::post('auth/register/otp/verify', 'verifyRegister')->name('auth.register.otp.verify');
            Route::post('auth/login/otp/request', 'requestLoginOtp')->name('auth.login.otp.request');
            Route::post('auth/login/otp/verify', 'verifyLogin')->name('auth.login.otp.verify');
        });
        Route::middleware(['auth:sanctum', 'customer.auth'])->group(function (): void {
            Route::get('auth/me', 'me')->name('auth.me');
            Route::post('auth/logout', 'logout')->name('auth.logout');
            Route::get('auth/devices', 'devices')->name('auth.devices.index');
            Route::delete('auth/devices/{id}', 'revokeDevice')->whereUuid('id')->name('auth.devices.destroy');
            Route::get('profile', 'me')->name('profile.show');
            Route::patch('profile', 'updateProfile')->name('profile.update');
            Route::get('profile/image', 'profileImage')->name('profile.image');
            Route::post('profile/phone/request-change', 'requestPhoneChange')->name('profile.phone.request-change');
            Route::post('profile/phone/confirm-change', 'confirmPhoneChange')->name('profile.phone.confirm-change');
            Route::post('account/deletion/request', 'requestDeletion')->name('account.deletion.request');
            Route::post('account/deletion/confirm', 'confirmDeletion')->name('account.deletion.confirm');
        });
    });
});

/**
 * Identity API routes are added with their implementing use cases.
 * Customer routes require auth:sanctum. Administrative routes require
 * a staff bearer token, completed MFA, and operation-specific permissions.
 */
