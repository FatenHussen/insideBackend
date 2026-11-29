<?php

use Illuminate\Support\Facades\Route;
use Modules\Organizations\Http\Controllers\Api\V1\OrganizationController;

Route::get('public/organizations/{organization}', [OrganizationController::class, 'publicShow'])->whereUuid('organization')->name('public.organizations.show');
Route::get('public/organizations/{organization}/logo', [OrganizationController::class, 'logo'])->whereUuid('organization')->name('public.organizations.logo');

Route::prefix('mobile/organizations')->name('mobile.organizations.')->middleware(['auth:sanctum', 'customer.auth'])->group(function (): void {
    Route::post('', [OrganizationController::class, 'store'])->name('store');
    Route::get('me', [OrganizationController::class, 'mine'])->name('mine');
    Route::patch('{organization}', [OrganizationController::class, 'update'])->whereUuid('organization')->name('update');
    Route::post('{organization}/documents', [OrganizationController::class, 'uploadDocument'])->whereUuid('organization')->name('documents.store');
    Route::post('{organization}/submit-verification', [OrganizationController::class, 'submit'])->whereUuid('organization')->name('verification.submit');
    Route::get('{organization}/verification', [OrganizationController::class, 'verification'])->whereUuid('organization')->name('verification.show');
});

Route::prefix('admin/organizations')->name('admin.organizations.')->middleware(['web', 'staff.auth'])->group(function (): void {
    Route::get('', [OrganizationController::class, 'adminIndex'])->middleware('permission:organizations.view,staff')->name('index');
    Route::get('verifications', [OrganizationController::class, 'adminVerifications'])->middleware('permission:organizations.review,staff')->name('verifications.index');
    Route::get('documents/{document}', [OrganizationController::class, 'document'])->whereUuid('document')->middleware('permission:organizations.documents.view,staff')->name('documents.show');
    Route::post('verifications/{verification}/decision', [OrganizationController::class, 'decide'])->whereUuid('verification')->middleware('permission:organizations.review,staff')->name('verifications.decision');
});
