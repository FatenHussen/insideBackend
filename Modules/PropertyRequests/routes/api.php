<?php

use Illuminate\Support\Facades\Route;
use Modules\PropertyRequests\Http\Controllers\Api\V1\AdminRequestController;
use Modules\PropertyRequests\Http\Controllers\Api\V1\RequestSettingsController;
use Modules\PropertyRequests\Http\Controllers\Api\V1\SeekerRequestController;

/**
 * M08 PropertyRequests, D1 (FR-REQ-01–06, FR-ADM-02, UC-12–15/37/38/53).
 *
 * Requests are private to INSIDE (BR-06/07): there is no public or office
 * route. Seeker routes are scoped to the caller; staff routes combine the
 * operation permission below with the assignment record scope
 * (`requests.view_all` sees every request, anyone else only their own).
 */
Route::prefix('mobile/requests')->name('mobile.requests.')->middleware(['auth:sanctum', 'customer.auth'])->group(function (): void {
    Route::get('', [SeekerRequestController::class, 'index'])->name('index');
    Route::post('', [SeekerRequestController::class, 'store'])->name('store');
    Route::get('{propertyRequest}', [SeekerRequestController::class, 'show'])->whereUuid('propertyRequest')->name('show');
    Route::patch('{propertyRequest}', [SeekerRequestController::class, 'update'])->whereUuid('propertyRequest')->name('update');
    /** Screen 1:10385 «حذف»: hides a rejected or closed request from its seeker only. */
    Route::delete('{propertyRequest}', [SeekerRequestController::class, 'destroy'])->whereUuid('propertyRequest')->name('destroy');
    Route::post('{propertyRequest}/close', [SeekerRequestController::class, 'close'])->whereUuid('propertyRequest')->name('close');
    Route::post('{propertyRequest}/continuation', [SeekerRequestController::class, 'answerContinuation'])->whereUuid('propertyRequest')->name('continuation');
    Route::get('{propertyRequest}/matches', [SeekerRequestController::class, 'matches'])->whereUuid('propertyRequest')->name('matches');
    Route::get('{propertyRequest}/offers', [SeekerRequestController::class, 'offers'])->whereUuid('propertyRequest')->name('offers.index');
    Route::post('{propertyRequest}/offers/{offer}/response', [SeekerRequestController::class, 'respond'])
        ->whereUuid(['propertyRequest', 'offer'])->name('offers.respond');
});

Route::prefix('admin/requests')->name('admin.requests.')->middleware(['staff.auth'])->group(function (): void {
    Route::get('settings', [RequestSettingsController::class, 'show'])->middleware('permission:settings.view,staff')->name('settings.show');
    Route::put('settings', [RequestSettingsController::class, 'update'])->middleware('permission:settings.manage,staff')->name('settings.update');

    Route::get('', [AdminRequestController::class, 'index'])->middleware('permission:requests.view|requests.view_all,staff')->name('index');
    Route::get('{propertyRequest}', [AdminRequestController::class, 'show'])->whereUuid('propertyRequest')
        ->middleware('permission:requests.view|requests.view_all,staff')->name('show');
    Route::get('{propertyRequest}/matches', [AdminRequestController::class, 'matches'])->whereUuid('propertyRequest')
        ->middleware('permission:requests.view|requests.view_all,staff')->name('matches');
    Route::post('{propertyRequest}/notes', [AdminRequestController::class, 'addNote'])->whereUuid('propertyRequest')
        ->middleware('permission:requests.view|requests.view_all,staff')->name('notes.store');
    Route::post('{propertyRequest}/accept', [AdminRequestController::class, 'accept'])->whereUuid('propertyRequest')
        ->middleware('permission:requests.accept,staff')->name('accept');
    Route::post('{propertyRequest}/reject', [AdminRequestController::class, 'reject'])->whereUuid('propertyRequest')
        ->middleware('permission:requests.reject,staff')->name('reject');
    Route::post('{propertyRequest}/merge', [AdminRequestController::class, 'merge'])->whereUuid('propertyRequest')
        ->middleware('permission:requests.merge,staff')->name('merge');
    Route::post('{propertyRequest}/assign', [AdminRequestController::class, 'assign'])->whereUuid('propertyRequest')
        ->middleware('permission:requests.assign,staff')->name('assign');
    Route::post('{propertyRequest}/offers', [AdminRequestController::class, 'sendOffers'])->whereUuid('propertyRequest')
        ->middleware('permission:offers.send,staff')->name('offers.store');
    /** UC-38 step 7: the follow-up employee closes the request with a reason. */
    Route::post('{propertyRequest}/close', [AdminRequestController::class, 'close'])->whereUuid('propertyRequest')
        ->middleware('permission:offers.send,staff')->name('close');
    /** UC-38 A1 / BR-34: logged reveal of the seeker's number for an in-scope request. */
    Route::post('{propertyRequest}/seeker-phone/reveal', [AdminRequestController::class, 'revealSeekerPhone'])->whereUuid('propertyRequest')
        ->middleware('permission:sensitive_data.reveal,staff')->name('seeker-phone.reveal');
});
