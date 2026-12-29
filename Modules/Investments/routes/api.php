<?php

use Illuminate\Support\Facades\Route;
use Modules\Investments\Http\Controllers\Api\V1\CompanyOpportunityController;
use Modules\Investments\Http\Controllers\Api\V1\DeveloperProjectController;
use Modules\Investments\Http\Controllers\Api\V1\ProjectFavoriteController;
use Modules\Investments\Http\Controllers\Api\V1\PublicInvestmentController;
use Modules\Investments\Http\Controllers\Api\V1\PublicPublisherController;
use Modules\Investments\Http\Controllers\Api\V1\SeekerInterestController;
use Modules\Investments\Http\Controllers\Api\V1\StaffDisclaimerController;
use Modules\Investments\Http\Controllers\Api\V1\StaffInterestController;
use Modules\Investments\Http\Controllers\Api\V1\StaffOpportunityController;
use Modules\Investments\Http\Controllers\Api\V1\StaffProjectController;
use Modules\Investments\Http\Controllers\Api\V1\StaffReviewController;

/**
 * M13 Investments, D3 (FR-INV-02..06, FR-ADM-14). Every route sits behind the
 * `feature:investments` gate and answers 404 until it opens. Customer routes
 * require auth:sanctum; administrative routes require a staff bearer token,
 * completed MFA, and operation-specific permissions. There is no payment,
 * wallet or collection route (BR-26).
 */
Route::prefix('public/investments')->name('public.investments.')->middleware(['feature:investments'])
    ->controller(PublicInvestmentController::class)->group(function (): void {
        Route::get('disclaimer', 'disclaimer')->name('disclaimer');
        Route::get('projects', 'projects')->name('projects.index');
        Route::get('projects/{project}', 'project')->whereUuid('project')->name('projects.show');
        Route::get('projects/{project}/media/{media}', 'projectMedia')->whereUuid('project')->whereUuid('media')->name('projects.media.show');
        Route::get('opportunities', 'opportunities')->name('opportunities.index');
        Route::get('opportunities/{opportunity}', 'opportunity')->whereUuid('opportunity')->name('opportunities.show');
        Route::get('opportunities/{opportunity}/files/{file}', 'opportunityFile')->whereUuid('opportunity')->whereUuid('file')->name('opportunities.files.show');
    });

Route::prefix('public/investments')->name('public.investments.')->middleware(['feature:investments'])
    ->controller(PublicPublisherController::class)->group(function (): void {
        Route::get('developers/{organization}', 'developer')->whereUuid('organization')->name('developers.show');
        Route::get('companies/{organization}', 'company')->whereUuid('organization')->name('companies.show');
    });

Route::prefix('mobile/investments')->name('mobile.investments.')->middleware(['feature:investments', 'auth:sanctum', 'customer.auth'])->group(function (): void {
    Route::prefix('developer/projects')->name('developer.projects.')->controller(DeveloperProjectController::class)->group(function (): void {
        Route::get('', 'index')->name('index');
        Route::post('', 'store')->name('store');
        Route::get('{project}', 'show')->whereUuid('project')->name('show');
        Route::patch('{project}', 'update')->whereUuid('project')->name('update');
        Route::delete('{project}', 'destroy')->whereUuid('project')->name('destroy');
        Route::post('{project}/media', 'addMedia')->whereUuid('project')->name('media.store');
        Route::get('{project}/media/{media}', 'media')->whereUuid('project')->whereUuid('media')->name('media.show');
        Route::delete('{project}/media/{media}', 'removeMedia')->whereUuid('project')->whereUuid('media')->name('media.destroy');
        Route::post('{project}/submit', 'submit')->whereUuid('project')->name('submit');
        Route::post('{project}/progress-updates', 'storeProgressUpdate')->whereUuid('project')->name('progress-updates.store');
        Route::patch('{project}/units/{unit}', 'updateUnit')->whereUuid('project')->whereUuid('unit')->name('units.update');
    });

    Route::prefix('company/opportunities')->name('company.opportunities.')->controller(CompanyOpportunityController::class)->group(function (): void {
        Route::get('', 'index')->name('index');
        Route::post('', 'store')->name('store');
        Route::get('{opportunity}', 'show')->whereUuid('opportunity')->name('show');
        Route::patch('{opportunity}', 'update')->whereUuid('opportunity')->name('update');
        Route::delete('{opportunity}', 'destroy')->whereUuid('opportunity')->name('destroy');
        Route::post('{opportunity}/files', 'addFile')->whereUuid('opportunity')->name('files.store');
        Route::get('{opportunity}/files/{file}', 'file')->whereUuid('opportunity')->whereUuid('file')->name('files.show');
        Route::delete('{opportunity}/files/{file}', 'removeFile')->whereUuid('opportunity')->whereUuid('file')->name('files.destroy');
        Route::post('{opportunity}/submit', 'submit')->whereUuid('opportunity')->name('submit');
        Route::post('{opportunity}/close', 'close')->whereUuid('opportunity')->name('close');
        Route::post('{opportunity}/completion-updates', 'storeCompletionUpdate')->whereUuid('opportunity')->name('completion-updates.store');
    });

    Route::controller(ProjectFavoriteController::class)->group(function (): void {
        Route::get('favorites/projects', 'index')->name('favorites.projects.index');
        Route::post('projects/{project}/favorite', 'store')->whereUuid('project')->name('projects.favorite.store');
        Route::delete('projects/{project}/favorite', 'destroy')->whereUuid('project')->name('projects.favorite.destroy');
    });

    Route::controller(SeekerInterestController::class)->group(function (): void {
        Route::get('interests', 'index')->name('interests.index');
        Route::post('opportunities/{opportunity}/interest', 'store')->whereUuid('opportunity')->middleware('throttle:30,1')->name('opportunities.interest.store');
        Route::get('opportunities/{opportunity}/interest', 'show')->whereUuid('opportunity')->name('opportunities.interest.show');
    });
});

Route::prefix('admin/investments')->name('admin.investments.')->middleware(['feature:investments', 'staff.auth'])->group(function (): void {
    Route::prefix('reviews')->name('reviews.')->controller(StaffReviewController::class)->middleware('permission:investments.review,staff')->group(function (): void {
        Route::get('', 'index')->name('index');
        Route::get('{task}', 'show')->whereUuid('task')->name('show');
        Route::post('{task}/claim', 'claim')->whereUuid('task')->name('claim');
        Route::post('{task}/release', 'release')->whereUuid('task')->name('release');
        Route::post('{task}/decision', 'decide')->whereUuid('task')->name('decision');
    });

    Route::prefix('projects')->name('projects.')->controller(StaffProjectController::class)->group(function (): void {
        Route::get('', 'index')->middleware('permission:investments.view,staff')->name('index');
        Route::post('', 'store')->middleware('permission:investments.publish_inside,staff')->name('store');
        Route::get('{project}', 'show')->whereUuid('project')->middleware('permission:investments.view,staff')->name('show');
        Route::patch('{project}', 'update')->whereUuid('project')->middleware('permission:investments.publish_inside,staff')->name('update');
        Route::post('{project}/media', 'addMedia')->whereUuid('project')->middleware('permission:investments.publish_inside,staff')->name('media.store');
        Route::get('{project}/media/{media}', 'media')->whereUuid('project')->whereUuid('media')->middleware('permission:investments.view,staff')->name('media.show');
        Route::delete('{project}/media/{media}', 'removeMedia')->whereUuid('project')->whereUuid('media')->middleware('permission:investments.publish_inside,staff')->name('media.destroy');
        Route::patch('{project}/units/{unit}', 'updateUnit')->whereUuid('project')->whereUuid('unit')->middleware('permission:investments.publish_inside,staff')->name('units.update');
        Route::post('{project}/publish', 'publish')->whereUuid('project')->middleware('permission:investments.publish_inside,staff')->name('publish');
        Route::post('{project}/progress-updates', 'storeProgressUpdate')->whereUuid('project')->middleware('permission:investments.publish_inside,staff')->name('progress-updates.store');
    });

    Route::prefix('opportunities')->name('opportunities.')->controller(StaffOpportunityController::class)->group(function (): void {
        Route::get('', 'index')->middleware('permission:investments.view,staff')->name('index');
        Route::post('', 'store')->middleware('permission:investments.publish_inside,staff')->name('store');
        Route::get('{opportunity}', 'show')->whereUuid('opportunity')->middleware('permission:investments.view,staff')->name('show');
        Route::patch('{opportunity}', 'update')->whereUuid('opportunity')->middleware('permission:investments.publish_inside,staff')->name('update');
        Route::post('{opportunity}/files', 'addFile')->whereUuid('opportunity')->middleware('permission:investments.publish_inside,staff')->name('files.store');
        Route::get('{opportunity}/files/{file}', 'file')->whereUuid('opportunity')->whereUuid('file')->middleware('permission:investments.view,staff')->name('files.show');
        Route::delete('{opportunity}/files/{file}', 'removeFile')->whereUuid('opportunity')->whereUuid('file')->middleware('permission:investments.publish_inside,staff')->name('files.destroy');
        Route::post('{opportunity}/publish', 'publish')->whereUuid('opportunity')->middleware('permission:investments.publish_inside,staff')->name('publish');
    });

    Route::prefix('interests')->name('interests.')->controller(StaffInterestController::class)->middleware('permission:investment_interests.export,staff')->group(function (): void {
        Route::get('', 'index')->name('index');
        Route::get('export', 'export')->name('export');
        Route::post('{interest}/reveal-phone', 'revealPhone')->whereUuid('interest')->middleware('permission:sensitive_data.reveal,staff')->name('reveal-phone');
    });

    Route::prefix('disclaimers')->name('disclaimers.')->controller(StaffDisclaimerController::class)->middleware('permission:investment_disclaimer.manage,staff')->group(function (): void {
        Route::get('', 'index')->name('index');
        Route::post('', 'store')->name('store');
    });
});
