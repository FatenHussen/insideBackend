<?php

use App\Http\Controllers\AppLinksController;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * App-link files for the share links, served without a session. The website
 * pages themselves live in the modules: the landing page and legal texts in
 * Content, the /p/… and /offices/… fallbacks in Search.
 */
Route::withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class, EncryptCookies::class, AddQueuedCookiesToResponse::class])
    ->group(function (): void {
        Route::get('.well-known/assetlinks.json', [AppLinksController::class, 'assetLinks'])->name('web.well-known.assetlinks');
        Route::get('.well-known/apple-app-site-association', [AppLinksController::class, 'appleAppSiteAssociation'])->name('web.well-known.apple');
    });
