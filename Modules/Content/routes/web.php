<?php

use Illuminate\Support\Facades\Route;
use Modules\Content\Http\Controllers\Api\V1\LegalPageController;
use Modules\Content\Http\Controllers\WebsiteController;

/**
 * The public website: the landing page and the published terms of use and
 * privacy policy, written in the dashboard (Figma 1:7444).
 */
Route::get('/', [WebsiteController::class, 'landing'])->name('web.landing');
Route::get('terms', [LegalPageController::class, 'web'])->defaults('type', 'terms')->name('web.terms');
Route::get('privacy', [LegalPageController::class, 'web'])->defaults('type', 'privacy')->name('web.privacy');
