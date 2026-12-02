<?php

use Illuminate\Support\Facades\Route;
use Modules\Organizations\Http\Controllers\Api\V1\OrganizationController;
use Modules\Organizations\Http\Controllers\Api\V1\StaffOrganizationController;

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
    Route::get('', [StaffOrganizationController::class, 'index'])->middleware('permission:organizations.view,staff')->name('index');
    Route::get('verifications', [StaffOrganizationController::class, 'verifications'])->middleware('permission:organizations.review,staff')->name('verifications.index');
    Route::get('verifications/{verification}', [StaffOrganizationController::class, 'verification'])->whereUuid('verification')->middleware('permission:organizations.review,staff')->name('verifications.show');
    Route::get('documents/{document}', [OrganizationController::class, 'document'])->whereUuid('document')->middleware('permission:organizations.documents.view,staff')->name('documents.show');
    Route::post('verifications/{verification}/decision', [OrganizationController::class, 'decide'])->whereUuid('verification')->middleware('permission:organizations.review,staff')->name('verifications.decision');
    Route::get('{organization}', [StaffOrganizationController::class, 'show'])->whereUuid('organization')->middleware('permission:organizations.view,staff')->name('show');
    Route::post('{organization}/suspend', [StaffOrganizationController::class, 'suspend'])->whereUuid('organization')->middleware('permission:organizations.manage,staff')->name('suspend');
    Route::post('{organization}/reactivate', [StaffOrganizationController::class, 'reactivate'])->whereUuid('organization')->middleware('permission:organizations.manage,staff')->name('reactivate');
});
