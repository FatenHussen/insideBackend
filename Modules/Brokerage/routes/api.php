<?php

use Illuminate\Support\Facades\Route;
use Modules\Brokerage\Http\Controllers\Api\V1\BrokerageConsentRegisterController;
use Modules\Brokerage\Http\Controllers\Api\V1\BrokerageReportController;
use Modules\Brokerage\Http\Controllers\Api\V1\BrokerageTermsController;
use Modules\Brokerage\Http\Controllers\Api\V1\InquiryAdministrationController;
use Modules\Brokerage\Http\Controllers\Api\V1\SeekerInquiryController;

/**
 * M09 Brokerage, D1: terms versioning (FR-ADM-11, UC-17/UC-47) and the
 * stage-7 inquiry, follow-up, deal and commission workflow (FR-SRCH-06,
 * FR-ADM-03, UC-09/UC-39). Commission is collected offline only (BR-05); there
 * is no electronic collection route.
 */
Route::get('public/brokerage-terms/current', [BrokerageTermsController::class, 'publicCurrent'])->name('public.brokerage-terms.current');

Route::prefix('mobile/brokerage-terms')->name('mobile.brokerage-terms.')->middleware(['auth:sanctum', 'customer.auth'])->group(function (): void {
    Route::get('me', [BrokerageTermsController::class, 'myConsent'])->name('me');
    Route::post('accept', [BrokerageTermsController::class, 'accept'])->name('accept');
});

Route::prefix('admin/brokerage-terms')->name('admin.brokerage-terms.')->middleware(['staff.auth'])->group(function (): void {
    Route::get('', [BrokerageTermsController::class, 'adminIndex'])->middleware('permission:brokerage_terms.view,staff')->name('index');
    Route::post('', [BrokerageTermsController::class, 'store'])->middleware('permission:brokerage_terms.manage,staff')->name('store');
    Route::get('consents', [BrokerageConsentRegisterController::class, 'index'])->middleware('permission:brokerage_terms.view,staff')->name('consents.index');
    Route::get('{version}', [BrokerageTermsController::class, 'adminShow'])->whereUuid('version')->middleware('permission:brokerage_terms.view,staff')->name('show');
    Route::patch('{version}', [BrokerageTermsController::class, 'update'])->whereUuid('version')->middleware('permission:brokerage_terms.manage,staff')->name('update');
    Route::delete('{version}', [BrokerageTermsController::class, 'destroy'])->whereUuid('version')->middleware('permission:brokerage_terms.manage,staff')->name('destroy');
    Route::post('{version}/publish', [BrokerageTermsController::class, 'publish'])->whereUuid('version')->middleware('permission:brokerage_terms.publish,staff')->name('publish');
    Route::get('{version}/consents', [BrokerageTermsController::class, 'consents'])->whereUuid('version')->middleware('permission:brokerage_terms.view,staff')->name('consents');
});

/** FR-SRCH-06 / UC-09: a signed-in seeker contacts INSIDE about an owner listing. */
Route::prefix('mobile/inquiries')->name('mobile.inquiries.')->middleware(['auth:sanctum', 'customer.auth'])->group(function (): void {
    Route::get('', [SeekerInquiryController::class, 'index'])->name('index');
    Route::post('', [SeekerInquiryController::class, 'store'])->name('store');
});

/** FR-ADM-03 / UC-39: follow-up queue, stages, deal, commission and logged reveals. */
Route::prefix('admin/inquiries')->name('admin.inquiries.')->middleware(['staff.auth'])->group(function (): void {
    Route::get('', [InquiryAdministrationController::class, 'index'])->middleware('permission:inquiries.view|inquiries.view_all|inquiries.assign,staff')->name('index');
    Route::get('{inquiry}', [InquiryAdministrationController::class, 'show'])->whereUuid('inquiry')->middleware('permission:inquiries.view|inquiries.view_all|inquiries.assign,staff')->name('show');
    Route::post('{inquiry}/assign', [InquiryAdministrationController::class, 'assign'])->whereUuid('inquiry')->middleware('permission:inquiries.assign,staff')->name('assign');
    Route::post('{inquiry}/stage', [InquiryAdministrationController::class, 'changeStage'])->whereUuid('inquiry')->middleware('permission:inquiries.update,staff')->name('stage');
    Route::post('{inquiry}/notes', [InquiryAdministrationController::class, 'addNote'])->whereUuid('inquiry')->middleware('permission:inquiries.update,staff')->name('notes.store');
    Route::post('{inquiry}/deal', [InquiryAdministrationController::class, 'recordDeal'])->whereUuid('inquiry')->middleware('permission:deals.create,staff')->name('deal.store');
    Route::post('{inquiry}/commission', [InquiryAdministrationController::class, 'recordCommission'])->whereUuid('inquiry')->middleware('permission:commissions.record,staff')->name('commission.store');
    Route::post('{inquiry}/commission/collect', [InquiryAdministrationController::class, 'collectCommission'])->whereUuid('inquiry')->middleware('permission:commissions.collect,staff')->name('commission.collect');
    Route::post('{inquiry}/commission/adjust', [InquiryAdministrationController::class, 'adjustCommission'])->whereUuid('inquiry')->middleware('permission:commissions.adjust,staff')->name('commission.adjust');
    Route::post('{inquiry}/commission/collections/{collection}/reverse', [InquiryAdministrationController::class, 'reverseCollection'])->whereUuid('inquiry')->whereUuid('collection')->middleware('permission:commissions.adjust,staff')->name('commission.collections.reverse');
    Route::post('{inquiry}/seeker/reveal', [InquiryAdministrationController::class, 'revealSeeker'])->whereUuid('inquiry')->middleware('permission:sensitive_data.reveal,staff')->name('seeker.reveal');
    Route::post('{inquiry}/owner/reveal', [InquiryAdministrationController::class, 'revealOwner'])->whereUuid('inquiry')->middleware('permission:sensitive_data.reveal,staff')->name('owner.reveal');
});

/**
 * FR-ADM-03 AC-3: monthly per-employee report. Exporting it is a separate,
 * audited grant held by the administrator (business decision 2026-12-21).
 */
Route::prefix('admin/brokerage-reports')->name('admin.brokerage-reports.')->middleware(['staff.auth', 'permission:brokerage_reports.view,staff'])->group(function (): void {
    Route::get('monthly', [BrokerageReportController::class, 'monthly'])->name('monthly');
    Route::get('monthly/export', [BrokerageReportController::class, 'export'])->middleware('permission:brokerage_reports.export,staff')->name('monthly.export');
});
