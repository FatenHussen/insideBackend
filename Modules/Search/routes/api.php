<?php

use Illuminate\Support\Facades\Route;
use Modules\Search\Http\Controllers\Api\V1\PublicListingController;
use Modules\Search\Http\Controllers\Api\V1\PublicOfficeController;

/**
 * M06 Search, D1 public read (FR-SRCH-01/02/03/04).
 *
 * These routes read published listings only. Owner listing creation, revision
 * and review belong to M05 Listings and M07 Moderation and are not routed here.
 */
/** FR-SRCH-10: the office directory, then the stable public office page. */
Route::get('public/offices', [PublicOfficeController::class, 'index'])->name('public.offices.index');
Route::get('public/offices/{slug}', [PublicOfficeController::class, 'show'])
    ->where('slug', '[a-z0-9-]{1,191}')->name('public.offices.show');
/** FR-SRCH-05/10: the office page's own call and WhatsApp buttons, counted for metrics. */
Route::post('public/offices/{slug}/contact', [PublicOfficeController::class, 'officeContact'])
    ->where('slug', '[a-z0-9-]{1,191}')->middleware('throttle:60,1')->name('public.offices.contact');

Route::prefix('public/listings')->name('public.listings.')->group(function (): void {
    Route::get('', [PublicListingController::class, 'index'])->name('index');
    /** FR-SRCH-05: direct office contact, counted for metrics. */
    Route::post('{listing}/contact', [PublicOfficeController::class, 'contact'])->whereUuid('listing')
        ->middleware('throttle:60,1')->name('contact');
    Route::get('home', [PublicListingController::class, 'home'])->name('home');
    /** FR-SRCH-08: open a listing by the number on its card or share message. */
    Route::get('reference/{reference}', [PublicListingController::class, 'showByReference'])
        ->where('reference', '[A-Za-z0-9-]{1,32}')->name('reference.show');
    Route::get('reference/{reference}/similar', [PublicListingController::class, 'similarByReference'])
        ->where('reference', '[A-Za-z0-9-]{1,32}')->name('reference.similar');
    Route::get('{listing}', [PublicListingController::class, 'show'])->whereUuid('listing')->name('show');
    /** UC-07 alt. 1: suggestions for a listing that is no longer available. */
    Route::get('{listing}/similar', [PublicListingController::class, 'similar'])->whereUuid('listing')->name('similar');
    Route::get('{listing}/images/{image}', [PublicListingController::class, 'image'])
        ->whereUuid('listing')->whereUuid('image')->name('images.show');
});

/** FR-SRCH-04 favorites belong to the authenticated seeker. */
Route::prefix('mobile/favorites')->name('mobile.favorites.')->middleware(['auth:sanctum', 'customer.auth'])->group(function (): void {
    Route::get('', [PublicListingController::class, 'favorites'])->name('index');
    Route::put('{listing}', [PublicListingController::class, 'addFavorite'])->whereUuid('listing')->name('store');
    Route::delete('{listing}', [PublicListingController::class, 'removeFavorite'])->whereUuid('listing')->name('destroy');
    /** Screen 11: the photo of a saved listing that has since been sold or rented. */
    Route::get('{listing}/cover', [PublicListingController::class, 'favoriteCover'])->whereUuid('listing')->name('cover');
});
