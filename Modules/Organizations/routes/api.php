<?php

use Illuminate\Support\Facades\Route;
use Modules\Organizations\Http\Controllers\Api\V1\CapabilityController;
use Modules\Organizations\Http\Controllers\Api\V1\OrganizationController;
use Modules\Organizations\Http\Controllers\Api\V1\StaffCapabilityController;
use Modules\Organizations\Http\Controllers\Api\V1\StaffOfficeRequirementController;
use Modules\Organizations\Http\Controllers\Api\V1\StaffOrganizationController;
use Modules\Organizations\Http\Controllers\Api\V1\StaffProfileChangeController;
use Modules\Organizations\Infrastructure\Persistence\Models\OrganizationCapability;

Route::get('public/organizations/{organization}', [OrganizationController::class, 'publicShow'])->whereUuid('organization')->name('public.organizations.show');
Route::get('public/organizations/{organization}/logo', [OrganizationController::class, 'logo'])->whereUuid('organization')->name('public.organizations.logo');
Route::get('public/organizations/{organization}/cover', [OrganizationController::class, 'cover'])->whereUuid('organization')->name('public.organizations.cover');

Route::prefix('mobile/organizations')->name('mobile.organizations.')->middleware(['auth:sanctum', 'customer.auth'])->group(function (): void {
    Route::post('', [OrganizationController::class, 'store'])->name('store');
    Route::get('me', [OrganizationController::class, 'mine'])->name('mine');
    Route::patch('{organization}', [OrganizationController::class, 'update'])->whereUuid('organization')->name('update');
    Route::get('{organization}/logo', [OrganizationController::class, 'ownerLogo'])->whereUuid('organization')->name('logo');
    Route::get('{organization}/cover', [OrganizationController::class, 'ownerCover'])->whereUuid('organization')->name('cover');
    Route::get('{organization}/documents', [OrganizationController::class, 'documents'])->whereUuid('organization')->name('documents.index');
    Route::post('{organization}/documents', [OrganizationController::class, 'uploadDocument'])->whereUuid('organization')->name('documents.store');
    Route::post('{organization}/submit-verification', [OrganizationController::class, 'submit'])->whereUuid('organization')->name('verification.submit');
    Route::get('{organization}/verification', [OrganizationController::class, 'verification'])->whereUuid('organization')->name('verification.show');
});

Route::prefix('admin/organizations')->name('admin.organizations.')->middleware(['staff.auth'])->group(function (): void {
    Route::get('', [StaffOrganizationController::class, 'index'])->middleware('permission:organizations.view,staff')->name('index');
    Route::get('verifications', [StaffOrganizationController::class, 'verifications'])->middleware('permission:organizations.review,staff')->name('verifications.index');
    Route::get('verifications/{verification}', [StaffOrganizationController::class, 'verification'])->whereUuid('verification')->middleware('permission:organizations.review,staff')->name('verifications.show');
    Route::post('verifications/{verification}/claim', [StaffOrganizationController::class, 'claimVerification'])->whereUuid('verification')->middleware('permission:organizations.review,staff')->name('verifications.claim');
    Route::post('verifications/{verification}/release', [StaffOrganizationController::class, 'releaseVerification'])->whereUuid('verification')->middleware('permission:organizations.review,staff')->name('verifications.release');
    Route::get('documents/{document}', [OrganizationController::class, 'document'])->whereUuid('document')->middleware('permission:organizations.documents.view,staff')->name('documents.show');
    Route::post('verifications/{verification}/decision', [OrganizationController::class, 'decide'])->whereUuid('verification')->middleware('permission:organizations.review,staff')->name('verifications.decision');
    /** A verified office's new name or registration number, waiting for review (Figma 1:16180). */
    Route::get('profile-changes', [StaffProfileChangeController::class, 'index'])->middleware('permission:organizations.review,staff')->name('profile-changes.index');
    Route::post('{organization}/profile-changes/{change}/decision', [StaffProfileChangeController::class, 'decide'])->whereUuid('organization')->whereUuid('change')->middleware('permission:organizations.review,staff')->name('profile-changes.decision');
    /** The office verification documents the app asks for; editing them needs organizations.manage. */
    Route::get('office-document-requirements', [StaffOfficeRequirementController::class, 'index'])->middleware('permission:organizations.review|organizations.manage,staff')->name('office-document-requirements.index');
    Route::post('office-document-requirements', [StaffOfficeRequirementController::class, 'store'])->middleware('permission:organizations.manage,staff')->name('office-document-requirements.store');
    Route::patch('office-document-requirements/{requirement}', [StaffOfficeRequirementController::class, 'update'])->whereUuid('requirement')->middleware('permission:organizations.manage,staff')->name('office-document-requirements.update');
    /** Dashboard «إضافة مكتب عقاري»: registered for an existing customer and verified at once. */
    Route::post('', [OrganizationController::class, 'staffStore'])->middleware('permission:organizations.create,staff')->name('store');
    Route::get('{organization}', [StaffOrganizationController::class, 'show'])->whereUuid('organization')->middleware('permission:organizations.view,staff')->name('show');
    /** Both the office page (organizations.view) and the review screen (organizations.review) show the images. */
    Route::get('{organization}/logo', [StaffOrganizationController::class, 'logo'])->whereUuid('organization')->middleware('permission:organizations.view|organizations.review,staff')->name('logo');
    Route::get('{organization}/cover', [StaffOrganizationController::class, 'cover'])->whereUuid('organization')->middleware('permission:organizations.view|organizations.review,staff')->name('cover');
    Route::post('{organization}/suspend', [StaffOrganizationController::class, 'suspend'])->whereUuid('organization')->middleware('permission:organizations.manage,staff')->name('suspend');
    Route::post('{organization}/reactivate', [StaffOrganizationController::class, 'reactivate'])->whereUuid('organization')->middleware('permission:organizations.manage,staff')->name('reactivate');
});

/**
 * FR-INV-01 / UC-30 (D3): developer and investment-company capabilities,
 * verified separately from the office. Closed until the investments gate
 * opens (GAP-019); until then a developer or company registration gets
 * ORGANIZATION_NOT_AN_OFFICE from the office document routes.
 */
Route::prefix('mobile/organizations/{organization}/capabilities')->name('mobile.organizations.capabilities.')
    ->whereUuid('organization')->middleware(['feature:investments', 'auth:sanctum', 'customer.auth'])
    ->controller(CapabilityController::class)->group(function (): void {
        Route::get('', 'index')->name('index');
        Route::post('', 'store')->name('store');
        Route::post('{type}/documents', 'uploadDocument')->whereIn('type', OrganizationCapability::VERIFIABLE_TYPES)->name('documents.store');
        Route::post('{type}/submit', 'submit')->whereIn('type', OrganizationCapability::VERIFIABLE_TYPES)->name('submit');
    });

Route::prefix('admin/organizations')->name('admin.organizations.')->middleware(['feature:investments', 'staff.auth'])
    ->controller(StaffCapabilityController::class)->group(function (): void {
        Route::get('capability-requests', 'index')->middleware('permission:organizations.capabilities.review,staff')->name('capability-requests.index');
        Route::get('capability-requests/{capabilityRequest}', 'show')->whereUuid('capabilityRequest')->middleware('permission:organizations.capabilities.review,staff')->name('capability-requests.show');
        Route::post('capability-requests/{capabilityRequest}/decision', 'decide')->whereUuid('capabilityRequest')->middleware('permission:organizations.capabilities.review,staff')->name('capability-requests.decision');
        Route::get('capability-documents/{capabilityDocument}', 'document')->whereUuid('capabilityDocument')->middleware('permission:organizations.capabilities.review,staff')->name('capability-documents.show');
        // Reviewers read the list to judge a request; whoever edits it must see it too.
        Route::get('document-requirements', 'requirements')->middleware('permission:organizations.capabilities.review|organizations.manage,staff')->name('document-requirements.index');
        Route::post('document-requirements', 'storeRequirement')->middleware('permission:organizations.manage,staff')->name('document-requirements.store');
        Route::patch('document-requirements/{requirement}', 'updateRequirement')->whereUuid('requirement')->middleware('permission:organizations.manage,staff')->name('document-requirements.update');
    });
