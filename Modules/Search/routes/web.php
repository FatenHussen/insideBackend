<?php

use Illuminate\Support\Facades\Route;
use Modules\Search\Http\Controllers\SharePageController;

/** FR-SRCH-08: the web side of a shared listing or office link. */
Route::get('p/{reference}', [SharePageController::class, 'listing'])->where('reference', '[A-Za-z0-9-]{1,32}')->name('web.listings.share');
Route::get('offices/{slug}', [SharePageController::class, 'office'])->where('slug', '[A-Za-z0-9-]{1,120}')->name('web.offices.share');

/** The investment share links; closed with the investments gate. */
Route::middleware('feature:investments')->group(function (): void {
    Route::get('projects/{project}', [SharePageController::class, 'project'])->whereUuid('project')->name('web.projects.share');
    Route::get('developers/{organization}', [SharePageController::class, 'developer'])->whereUuid('organization')->name('web.developers.share');
    Route::get('companies/{organization}', [SharePageController::class, 'company'])->whereUuid('organization')->name('web.companies.share');
});
