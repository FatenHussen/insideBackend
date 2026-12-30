<?php

use Illuminate\Support\Facades\Route;
use Modules\Listings\Http\Controllers\Api\V1\PublisherListingController;
use Modules\Listings\Http\Controllers\Api\V1\StaffListingController;
use Modules\Listings\Http\Controllers\Api\V1\StaffListingEntryController;

/**
 * M05 Listings, D1 (FR-LST-01–10). Public reads live in M06 Search; review
 * queues and decisions live in M07 Moderation. Owner paid featuring is D2 and
 * has no route.
 */
Route::prefix('mobile/listings')->name('mobile.listings.')->middleware(['auth:sanctum', 'customer.auth'])
    ->controller(PublisherListingController::class)->group(function (): void {
        Route::get('', 'index')->name('index');
        Route::get('eligibility', 'eligibility')->name('eligibility');
        Route::get('featuring', 'featuringOverview')->name('featuring');
        Route::post('', 'store')->name('store');
        Route::get('{listing}', 'show')->whereUuid('listing')->name('show');
        Route::patch('{listing}/draft', 'updateDraft')->whereUuid('listing')->name('draft.update');
        Route::delete('{listing}/draft', 'discardDraft')->whereUuid('listing')->name('draft.destroy');
        Route::post('{listing}/images', 'addImage')->whereUuid('listing')->name('images.store');
        Route::put('{listing}/images/order', 'reorderImages')->whereUuid('listing')->name('images.order');
        Route::get('{listing}/images/{image}', 'image')->whereUuid('listing')->whereUuid('image')->name('images.show');
        Route::delete('{listing}/images/{image}', 'removeImage')->whereUuid('listing')->whereUuid('image')->name('images.destroy');
        Route::post('{listing}/submit', 'submit')->whereUuid('listing')->name('submit');
        Route::post('{listing}/archive', 'archive')->whereUuid('listing')->name('archive');
        Route::post('{listing}/availability', 'respondToAvailability')->whereUuid('listing')->name('availability');
        Route::post('{listing}/show', 'showWithinLimit')->whereUuid('listing')->name('show-within-limit');
        Route::post('{listing}/hide', 'hideToMakeRoom')->whereUuid('listing')->name('hide-to-make-room');
        Route::post('{listing}/feature', 'feature')->whereUuid('listing')->name('feature');
        Route::delete('{listing}/feature', 'cancelFeature')->whereUuid('listing')->name('feature.cancel');
        Route::get('{listing}/price-history', 'priceHistory')->whereUuid('listing')->name('price-history');
    });

Route::prefix('admin/listings')->name('admin.listings.')->middleware(['staff.auth'])
    ->controller(StaffListingController::class)->group(function (): void {
        Route::get('', 'index')->middleware('permission:listings.view,staff')->name('index');
        Route::get('settings', 'settings')->middleware('permission:listings.view,staff')->name('settings.show');
        Route::put('settings', 'updateSettings')->middleware('permission:listings.settings.manage,staff')->name('settings.update');
        Route::get('contact-tasks', 'contactTasks')->middleware('permission:listings.follow_up,staff')->name('contact-tasks.index');
        Route::post('contact-tasks/{task}/resolve', 'resolveContactTask')->whereUuid('task')->middleware('permission:listings.follow_up,staff')->name('contact-tasks.resolve');
        Route::post('transfer-to-office', 'transferToOffice')->middleware('permission:listings.manage,staff')->name('transfer');
        Route::get('{listing}', 'show')->whereUuid('listing')->middleware('permission:listings.view,staff')->name('show');
        Route::get('{listing}/images/{image}/original', 'originalImage')->whereUuid('listing')->whereUuid('image')->middleware('permission:listings.originals.view,staff')->name('images.original');
        Route::post('{listing}/hide', 'hide')->whereUuid('listing')->middleware('permission:listings.manage,staff')->name('hide');
        Route::post('{listing}/unhide', 'unhide')->whereUuid('listing')->middleware('permission:listings.manage,staff')->name('unhide');
    });

/** Dashboard «إضافة عقار»: the team enters a listing for an owner or office and publishes it directly. */
Route::prefix('admin/listings')->name('admin.listings.')->middleware(['staff.auth', 'permission:listings.create,staff'])
    ->controller(StaffListingEntryController::class)->group(function (): void {
        Route::post('', 'store')->name('store');
        Route::patch('{listing}/draft', 'updateDraft')->whereUuid('listing')->name('draft.update');
        Route::post('{listing}/images', 'addImage')->whereUuid('listing')->name('images.store');
        Route::put('{listing}/images/order', 'reorderImages')->whereUuid('listing')->name('images.order');
        Route::delete('{listing}/images/{image}', 'removeImage')->whereUuid('listing')->whereUuid('image')->name('images.destroy');
        Route::post('{listing}/publish', 'publish')->whereUuid('listing')->name('publish');
    });
