<?php

use Illuminate\Support\Facades\Route;
use Modules\Subscriptions\Http\Controllers\Api\V1\PackageController;
use Modules\Subscriptions\Http\Controllers\Api\V1\PromotionController;
use Modules\Subscriptions\Http\Controllers\Api\V1\SocialPublicationController;
use Modules\Subscriptions\Http\Controllers\Api\V1\SpecialDiscountController;
use Modules\Subscriptions\Http\Controllers\Api\V1\SubscriptionChangeController;
use Modules\Subscriptions\Http\Controllers\Api\V1\SubscriptionController;

/**
 * M10 Subscriptions core, D1 (FR-ADM-05/06/07, FR-OFC-02/03).
 *
 * Online checkout, renewal, upgrade/downgrade and social publication are D2
 * and have no routes here: the price-difference arithmetic they need is still
 * unresolved under GAP-011. Self-service paid promoted placement is D3;
 * manual promotion (FR-ADM-07) is staff-only below.
 */
Route::prefix('mobile/subscriptions')->name('mobile.subscriptions.')->middleware(['auth:sanctum', 'customer.auth'])->group(function (): void {
    Route::get('packages', [SubscriptionController::class, 'availablePackages'])->name('packages');
    Route::get('me', [SubscriptionController::class, 'mine'])->name('mine');
    Route::post('trial', [SubscriptionController::class, 'claimTrial'])->name('trial.claim');
    Route::get('discounts', [SpecialDiscountController::class, 'mine'])->name('discounts');
});

Route::prefix('admin/subscriptions')->name('admin.subscriptions.')->middleware(['staff.auth'])->group(function (): void {
    Route::get('', [SubscriptionController::class, 'adminIndex'])->middleware('permission:subscriptions.view,staff')->name('index');
    Route::post('manual-activation', [SubscriptionController::class, 'activateManually'])->middleware('permission:subscriptions.activate_manually,staff')->name('manual-activation');
    Route::get('{subscription}', [SubscriptionController::class, 'adminShow'])->whereUuid('subscription')->middleware('permission:subscriptions.view,staff')->name('show');
    /** D2: the team cancels an office's pending downgrade; closed with the subscription-changes gate. */
    Route::delete('{subscription}/scheduled-change', [SubscriptionChangeController::class, 'staffCancelScheduledChange'])->whereUuid('subscription')
        ->middleware(['feature:subscription_changes', 'permission:subscriptions.activate_manually,staff'])->name('scheduled-change.destroy');
});

Route::prefix('admin/packages')->name('admin.packages.')->middleware(['staff.auth'])->group(function (): void {
    Route::get('', [PackageController::class, 'index'])->middleware('permission:packages.view,staff')->name('index');
    Route::post('', [PackageController::class, 'store'])->middleware('permission:packages.manage,staff')->name('store');
    Route::get('{package}', [PackageController::class, 'show'])->whereUuid('package')->middleware('permission:packages.view,staff')->name('show');
    Route::patch('{package}', [PackageController::class, 'update'])->whereUuid('package')->middleware('permission:packages.manage,staff')->name('update');
    Route::post('{package}/versions', [PackageController::class, 'storeVersion'])->whereUuid('package')->middleware('permission:packages.manage,staff')->name('versions.store');
    Route::patch('versions/{version}', [PackageController::class, 'updateVersion'])->whereUuid('version')->middleware('permission:packages.manage,staff')->name('versions.update');
    Route::post('versions/{version}/publish', [PackageController::class, 'publishVersion'])->whereUuid('version')->middleware('permission:packages.manage,staff')->name('versions.publish');
});

Route::prefix('admin/discounts')->name('admin.discounts.')->middleware(['staff.auth'])->group(function (): void {
    Route::get('', [SpecialDiscountController::class, 'adminIndex'])->middleware('permission:discounts.view,staff')->name('index');
    Route::post('', [SpecialDiscountController::class, 'store'])->middleware('permission:discounts.create,staff')->name('store');
    Route::get('{discount}', [SpecialDiscountController::class, 'adminShow'])->whereUuid('discount')->middleware('permission:discounts.view,staff')->name('show');
    Route::post('{discount}/revoke', [SpecialDiscountController::class, 'revoke'])->whereUuid('discount')->middleware('permission:discounts.create,staff')->name('revoke');
});

/** FR-ADM-07 AC-2 / UC-43 A1: manual office promotion and its public read. */
Route::get('public/promotions', [PromotionController::class, 'publicIndex'])->name('public.promotions.index');

Route::prefix('admin/promotions')->name('admin.promotions.')->middleware(['staff.auth'])->group(function (): void {
    Route::get('', [PromotionController::class, 'adminIndex'])->middleware('permission:promotions.view,staff')->name('index');
    Route::post('', [PromotionController::class, 'store'])->middleware('permission:promotions.activate_manually,staff')->name('store');
    Route::get('{promotion}', [PromotionController::class, 'adminShow'])->whereUuid('promotion')->middleware('permission:promotions.view,staff')->name('show');
    Route::post('{promotion}/cancel', [PromotionController::class, 'cancel'])->whereUuid('promotion')->middleware('permission:promotions.activate_manually,staff')->name('cancel');
});

/**
 * D2 — FR-OFC-08 / FR-ADM-13 social publication on INSIDE accounts. Built but
 * closed until the D2 gate opens (config inside.features.social_publication).
 */
Route::prefix('mobile/social-publications')->name('mobile.social-publications.')
    ->middleware(['feature:social_publication', 'auth:sanctum', 'customer.auth'])->group(function (): void {
        Route::get('', [SocialPublicationController::class, 'mine'])->name('index');
        Route::post('', [SocialPublicationController::class, 'store'])->name('store');
        Route::post('{publication}/cancel', [SocialPublicationController::class, 'cancel'])->whereUuid('publication')->name('cancel');
    });

Route::prefix('admin/social-publications')->name('admin.social-publications.')
    ->middleware(['feature:social_publication', 'staff.auth', 'permission:social_publications.manage,staff'])->group(function (): void {
        Route::get('', [SocialPublicationController::class, 'adminIndex'])->name('index');
        Route::post('{publication}/schedule', [SocialPublicationController::class, 'schedule'])->whereUuid('publication')->name('schedule');
        Route::post('{publication}/publish', [SocialPublicationController::class, 'publish'])->whereUuid('publication')->name('publish');
    });

/**
 * D2 — BR-30/UC-26 package changes: the upgrade/renewal/downgrade quote and a
 * downgrade scheduled for the next renewal. Built but closed until the gate
 * opens (config inside.features.subscription_changes); payment itself is the
 * external gateway's and has no route here.
 */
Route::prefix('mobile/subscriptions')->name('mobile.subscriptions.')
    ->middleware(['feature:subscription_changes', 'auth:sanctum', 'customer.auth'])->group(function (): void {
        Route::get('change-quote', [SubscriptionChangeController::class, 'quote'])->name('change-quote');
        Route::post('scheduled-change', [SubscriptionChangeController::class, 'scheduleDowngrade'])->name('scheduled-change.store');
        Route::delete('scheduled-change', [SubscriptionChangeController::class, 'cancelScheduledChange'])->name('scheduled-change.destroy');
    });
