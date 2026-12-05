<?php

use Illuminate\Support\Facades\Route;
use Modules\Search\Http\Controllers\Api\V1\PublicListingController;

/**
 * M06 Search, D1 public read (FR-SRCH-01/02/03/04).
 *
 * These routes read published listings only. Owner listing creation, revision
 * and review belong to M05 Listings and M07 Moderation and are not routed here.
 */
Route::prefix('public/listings')->name('public.listings.')->group(function (): void {
    Route::get('', [PublicListingController::class, 'index'])->name('index');
    Route::get('home', [PublicListingController::class, 'home'])->name('home');
    Route::get('{listing}', [PublicListingController::class, 'show'])->whereUuid('listing')->name('show');
    Route::get('{listing}/images/{image}', [PublicListingController::class, 'image'])
        ->whereUuid('listing')->whereUuid('image')->name('images.show');
});

/** FR-SRCH-04 favorites belong to the authenticated seeker. */
Route::prefix('mobile/favorites')->name('mobile.favorites.')->middleware(['auth:sanctum', 'customer.auth'])->group(function (): void {
    Route::get('', [PublicListingController::class, 'favorites'])->name('index');
    Route::put('{listing}', [PublicListingController::class, 'addFavorite'])->whereUuid('listing')->name('store');
    Route::delete('{listing}', [PublicListingController::class, 'removeFavorite'])->whereUuid('listing')->name('destroy');
});
