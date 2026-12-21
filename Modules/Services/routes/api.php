<?php

use Illuminate\Support\Facades\Route;
use Modules\Services\Http\Controllers\Api\V1\CustomerServiceRequestController;
use Modules\Services\Http\Controllers\Api\V1\ServiceTypeController;
use Modules\Services\Http\Controllers\Api\V1\StaffServiceRequestController;

/**
 * M12 Services, D1 (FR-SRV-01/02, FR-ADM-08, UC-16/44, BR-28).
 *
 * There is no payment route of any kind: value-added services are followed up
 * by phone and collected outside the application (BR-28, FR-SRV-01 AC-3).
 */
/** The "added services" screen lists the active catalog before sign-in. */
Route::get('public/service-types', [ServiceTypeController::class, 'publicIndex'])->middleware('throttle:60,1')->name('public.service-types.index');

Route::prefix('mobile')->name('mobile.')->middleware(['auth:sanctum', 'customer.auth'])->group(function (): void {
    Route::get('service-types', [ServiceTypeController::class, 'mobileIndex'])->name('service-types.index');

    Route::prefix('service-requests')->name('service-requests.')->group(function (): void {
        Route::get('', [CustomerServiceRequestController::class, 'index'])->name('index');
        Route::post('', [CustomerServiceRequestController::class, 'store'])->name('store');
        Route::get('{serviceRequest}', [CustomerServiceRequestController::class, 'show'])->whereUuid('serviceRequest')->name('show');
        Route::post('{serviceRequest}/cancel', [CustomerServiceRequestController::class, 'cancel'])->whereUuid('serviceRequest')->name('cancel');
    });
});

Route::prefix('admin/service-requests')->name('admin.service-requests.')->middleware(['staff.auth'])->group(function (): void {
    $viewer = 'permission:service_requests.view|service_requests.view_all,staff';

    Route::get('', [StaffServiceRequestController::class, 'index'])->middleware($viewer)->name('index');
    Route::get('{serviceRequest}', [StaffServiceRequestController::class, 'show'])->whereUuid('serviceRequest')->middleware($viewer)->name('show');
    Route::post('{serviceRequest}/claim', [StaffServiceRequestController::class, 'claim'])->whereUuid('serviceRequest')
        ->middleware([$viewer, 'permission:service_requests.update,staff'])->name('claim');
    Route::post('{serviceRequest}/assign', [StaffServiceRequestController::class, 'assign'])->whereUuid('serviceRequest')
        ->middleware('permission:service_requests.assign,staff')->name('assign');
    Route::post('{serviceRequest}/status', [StaffServiceRequestController::class, 'changeStatus'])->whereUuid('serviceRequest')
        ->middleware([$viewer, 'permission:service_requests.update,staff'])->name('status');
    Route::post('{serviceRequest}/reschedule', [StaffServiceRequestController::class, 'reschedule'])->whereUuid('serviceRequest')
        ->middleware([$viewer, 'permission:service_requests.update,staff'])->name('reschedule');
    Route::post('{serviceRequest}/notes', [StaffServiceRequestController::class, 'addNote'])->whereUuid('serviceRequest')
        ->middleware([$viewer, 'permission:service_requests.update,staff'])->name('notes.store');
    Route::post('{serviceRequest}/requester-phone/reveal', [StaffServiceRequestController::class, 'revealPhone'])->whereUuid('serviceRequest')
        ->middleware([$viewer, 'permission:sensitive_data.reveal,staff'])->name('requester-phone.reveal');
});

Route::prefix('admin/service-types')->name('admin.service-types.')->middleware(['staff.auth'])->group(function (): void {
    Route::get('', [ServiceTypeController::class, 'adminIndex'])
        ->middleware('permission:service_catalog.manage|service_requests.view|service_requests.view_all,staff')->name('index');
    Route::post('', [ServiceTypeController::class, 'store'])->middleware('permission:service_catalog.manage,staff')->name('store');
    Route::patch('{serviceType}', [ServiceTypeController::class, 'update'])->whereUuid('serviceType')->middleware('permission:service_catalog.manage,staff')->name('update');
    Route::delete('{serviceType}', [ServiceTypeController::class, 'destroy'])->whereUuid('serviceType')->middleware('permission:service_catalog.manage,staff')->name('destroy');
});
