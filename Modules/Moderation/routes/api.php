<?php

use Illuminate\Support\Facades\Route;
use Modules\Moderation\Http\Controllers\Api\V1\RejectionReasonController;
use Modules\Moderation\Http\Controllers\Api\V1\ReportController;
use Modules\Moderation\Http\Controllers\Api\V1\ReviewController;

/**
 * M07 Moderation, D1 (FR-ADM-01, FR-LST-04/10, FR-SRCH-09). Project,
 * progress and opportunity review are D3 and have no routes.
 */
Route::post('mobile/listing-reports', [ReportController::class, 'store'])
    ->middleware(['auth:sanctum', 'customer.auth', 'throttle:20,1'])->name('mobile.listing-reports.store');

Route::prefix('admin/reviews')->name('admin.reviews.')->middleware(['staff.auth'])->group(function (): void {
    Route::get('summary', [ReviewController::class, 'summary'])->middleware('permission:listings.review,staff')->name('summary');
    Route::get('reports', [ReportController::class, 'index'])->middleware('permission:listing_reports.manage,staff')->name('reports.index');
    Route::post('reports/{report}/claim', [ReportController::class, 'claimReport'])->whereUuid('report')->middleware('permission:listing_reports.manage,staff')->name('reports.claim');
    Route::post('reports/{report}/release', [ReportController::class, 'releaseReport'])->whereUuid('report')->middleware('permission:listing_reports.manage,staff')->name('reports.release');
    Route::post('reports/{report}/resolve', [ReportController::class, 'resolve'])->whereUuid('report')->middleware('permission:listing_reports.manage,staff')->name('reports.resolve');
    Route::get('duplicates', [ReportController::class, 'duplicates'])->middleware('permission:listings.review,staff')->name('duplicates.index');
    /** Only someone who may decide a candidate can hold it. */
    Route::post('duplicates/{candidate}/claim', [ReportController::class, 'claimDuplicate'])->whereUuid('candidate')->middleware('permission:listings.reject,staff')->name('duplicates.claim');
    Route::post('duplicates/{candidate}/release', [ReportController::class, 'releaseDuplicate'])->whereUuid('candidate')->middleware('permission:listings.reject,staff')->name('duplicates.release');
    Route::post('duplicates/{candidate}/decision', [ReportController::class, 'decideDuplicate'])->whereUuid('candidate')->middleware('permission:listings.reject,staff')->name('duplicates.decision');
    Route::get('rejection-reasons', [RejectionReasonController::class, 'index'])->middleware('permission:listings.review,staff')->name('rejection-reasons.index');
    Route::post('rejection-reasons', [RejectionReasonController::class, 'store'])->middleware('permission:rejection_reasons.manage,staff')->name('rejection-reasons.store');
    Route::patch('rejection-reasons/{reason}', [RejectionReasonController::class, 'update'])->whereUuid('reason')->middleware('permission:rejection_reasons.manage,staff')->name('rejection-reasons.update');
    Route::get('', [ReviewController::class, 'index'])->middleware('permission:listings.review,staff')->name('index');
    Route::get('{task}', [ReviewController::class, 'show'])->whereUuid('task')->middleware('permission:listings.review,staff')->name('show');
    Route::post('{task}/claim', [ReviewController::class, 'claim'])->whereUuid('task')->middleware('permission:listings.review,staff')->name('claim');
    Route::post('{task}/release', [ReviewController::class, 'release'])->whereUuid('task')->middleware('permission:listings.review,staff')->name('release');
    Route::post('{task}/decision', [ReviewController::class, 'decide'])->whereUuid('task')->middleware('permission:listings.review,staff')->name('decision');
});
