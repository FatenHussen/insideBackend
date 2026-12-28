<?php

use Illuminate\Support\Facades\Route;
use Modules\Content\Http\Controllers\Api\V1\AppScreenController;
use Modules\Content\Http\Controllers\Api\V1\BannerController;
use Modules\Content\Infrastructure\Persistence\Models\AppScreen;

/**
 * M15 Content: FR-ADM-15 AC-1 banners. FR-ADM-15 is classified "existing"
 * and no legacy contract is available (GAP-013), so parity with the current
 * application is unverified. Static pages are not duplicated here: privacy
 * and terms are Identity legal documents.
 */
Route::get('public/app-screens', [AppScreenController::class, 'publicIndex'])->name('public.app-screens.index');
Route::get('public/app-screens/{screen}/image', [AppScreenController::class, 'publicImage'])->whereIn('screen', AppScreen::KEYS)->name('public.app-screens.image');
Route::get('public/banners', [BannerController::class, 'publicIndex'])->name('public.banners.index');
Route::get('public/banners/{banner}/image', [BannerController::class, 'publicImage'])->whereUuid('banner')->name('public.banners.image');

Route::prefix('admin/app-screens')->name('admin.app-screens.')->middleware(['staff.auth'])->group(function (): void {
    Route::get('', [AppScreenController::class, 'adminIndex'])->middleware('permission:content.view,staff')->name('index');
    Route::get('{screen}', [AppScreenController::class, 'show'])->whereIn('screen', AppScreen::KEYS)->middleware('permission:content.view,staff')->name('show');
    Route::get('{screen}/image', [AppScreenController::class, 'adminImage'])->whereIn('screen', AppScreen::KEYS)->middleware('permission:content.view,staff')->name('image');
    Route::patch('{screen}', [AppScreenController::class, 'update'])->whereIn('screen', AppScreen::KEYS)->middleware('permission:content.manage,staff')->name('update');
    Route::post('{screen}/image', [AppScreenController::class, 'replaceImage'])->whereIn('screen', AppScreen::KEYS)->middleware('permission:content.manage,staff')->name('image.replace');
});

Route::prefix('admin/banners')->name('admin.banners.')->middleware(['staff.auth'])->group(function (): void {
    Route::get('', [BannerController::class, 'adminIndex'])->middleware('permission:content.view,staff')->name('index');
    Route::post('', [BannerController::class, 'store'])->middleware('permission:content.manage,staff')->name('store');
    Route::get('{banner}', [BannerController::class, 'show'])->whereUuid('banner')->middleware('permission:content.view,staff')->name('show');
    Route::get('{banner}/image', [BannerController::class, 'adminImage'])->whereUuid('banner')->middleware('permission:content.view,staff')->name('image');
    Route::patch('{banner}', [BannerController::class, 'update'])->whereUuid('banner')->middleware('permission:content.manage,staff')->name('update');
    Route::post('{banner}/image', [BannerController::class, 'replaceImage'])->whereUuid('banner')->middleware('permission:content.manage,staff')->name('image.replace');
    Route::delete('{banner}', [BannerController::class, 'destroy'])->whereUuid('banner')->middleware('permission:content.manage,staff')->name('destroy');
});
