<?php

use Illuminate\Support\Facades\Route;
use Modules\Search\Http\Controllers\SharePageController;

/** FR-SRCH-08: the web side of a shared listing or office link. */
Route::get('p/{reference}', [SharePageController::class, 'listing'])->where('reference', '[A-Za-z0-9-]{1,32}')->name('web.listings.share');
Route::get('offices/{slug}', [SharePageController::class, 'office'])->where('slug', '[A-Za-z0-9-]{1,120}')->name('web.offices.share');
